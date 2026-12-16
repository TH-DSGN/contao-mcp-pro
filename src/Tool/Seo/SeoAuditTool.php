<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Seo;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\Support\PagePaths;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Checks the meta data of regular pages: page title, description, robots and
 * canonical, including duplicates within a website.
 */
final class SeoAuditTool implements ToolInterface
{
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MIN = 50;

    public const DESCRIPTION_MAX = 160;

    public const ISSUES = [
        'missing_description' => 'warning',
        'description_too_long' => 'warning',
        'description_too_short' => 'info',
        'title_too_long' => 'warning',
        'duplicate_title' => 'warning',
        'duplicate_description' => 'warning',
        'noindex' => 'info',
        'custom_canonical' => 'info',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly PagePaths $paths,
    ) {
    }

    public function getName(): string
    {
        return 'seo_audit';
    }

    public function getDescription(): string
    {
        return 'Checks the SEO meta data of regular pages (tl_page): missing, too short or too long descriptions, too long titles, duplicate titles and descriptions within a website, noindex pages and custom canonical links, plus websites with canonical links disabled. Returns only pages with findings, with a summary per issue. Fix the findings with seo_update_bulk (dry_run first).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'root_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only pages of this website root (see page_list).'],
                'include_unpublished' => ['type' => 'boolean', 'description' => 'Also check unpublished pages (default: false).'],
                'issues' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::ISSUES)], 'description' => 'Only report these issues.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ListArguments::MAX_LIMIT, 'description' => 'Pages per call (default '.ListArguments::DEFAULT_LIMIT.').'],
                'offset' => ['type' => 'integer', 'minimum' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'SEO audit', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $rootFilter = isset($arguments['root_id']) ? (int) $arguments['root_id'] : null;
        $unpublished = (bool) ($arguments['include_unpublished'] ?? false);
        $only = \is_array($arguments['issues'] ?? null) ? array_values(array_intersect(array_map('strval', $arguments['issues']), array_keys(self::ISSUES))) : array_keys(self::ISSUES);
        $list = ListArguments::fromArguments(array_intersect_key($arguments, ['limit' => true, 'offset' => true]));

        $all = $this->connection->fetchAllAssociative('SELECT * FROM tl_page ORDER BY pid, sorting');
        $parents = array_column($all, 'pid', 'id');
        $readable = $this->guard->filterReadable('tl_page', $all);

        $pages = [];
        $roots = [];

        foreach ($readable as $row) {
            if ('root' === $row['type']) {
                $roots[(int) $row['id']] = $row;
            }

            if ('regular' !== $row['type'] || (!$unpublished && !$row['published'])) {
                continue;
            }

            $root = $this->rootOf((int) $row['id'], $parents);

            if (null !== $rootFilter && $root !== $rootFilter) {
                continue;
            }

            $pages[] = [...$row, '_root' => $root];
        }

        $findings = $this->findings($pages);
        $summary = array_fill_keys($only, 0);
        $items = [];

        foreach ($pages as $page) {
            $issues = array_values(array_filter($findings[(int) $page['id']] ?? [], static fn (array $issue): bool => \in_array($issue['code'], $only, true)));

            if ([] === $issues) {
                continue;
            }

            foreach ($issues as $issue) {
                ++$summary[$issue['code']];
            }

            $items[] = $page + ['_issues' => $issues];
        }

        $result = $list->paginate($items);

        $result['items'] = array_map(
            fn (array $page): array => [
                'id' => (int) $page['id'],
                'title' => self::text($page['title']),
                'page_title' => self::text($page['pageTitle']),
                'description' => self::text($page['description']),
                'robots' => (string) $page['robots'],
                'path' => $this->paths->of((int) $page['id'])['path'] ?? null,
                'root_id' => $page['_root'],
                'issues' => $page['_issues'],
            ],
            $result['items'],
        );

        $websites = [];

        foreach ($roots as $id => $root) {
            if ((null === $rootFilter || $rootFilter === $id) && !$root['enableCanonical']) {
                $websites[] = ['id' => $id, 'title' => self::text($root['title']), 'issue' => 'canonical_disabled', 'message' => 'Canonical links are disabled for this website (enableCanonical).'];
            }
        }

        return [
            'pages_checked' => \count($pages),
            'summary' => array_filter($summary),
            'websites' => $websites,
            ...$result,
            '_untrusted_fields' => ['items', 'websites'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $pages
     *
     * @return array<int, list<array{code: string, severity: string, message: string}>>
     */
    private function findings(array $pages): array
    {
        $findings = [];
        $titles = [];
        $descriptions = [];

        foreach ($pages as $page) {
            $id = (int) $page['id'];
            $robots = (string) $page['robots'];
            $title = self::text('' !== (string) $page['pageTitle'] ? $page['pageTitle'] : $page['title']);
            $description = self::text($page['description']);

            if ('' !== (string) $page['canonicalLink']) {
                $findings[$id][] = self::issue('custom_canonical', 'The page uses a custom canonical link.');
            }

            if (str_starts_with($robots, 'noindex')) {
                $findings[$id][] = self::issue('noindex', 'The page is excluded from search engines (robots "'.$robots.'").');

                continue;
            }

            if (mb_strlen($title) > self::TITLE_MAX) {
                $findings[$id][] = self::issue('title_too_long', \sprintf('The title has %d characters (recommended: up to %d).', mb_strlen($title), self::TITLE_MAX));
            }

            if ('' === $description) {
                $findings[$id][] = self::issue('missing_description', 'The page has no meta description.');
            } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
                $findings[$id][] = self::issue('description_too_long', \sprintf('The description has %d characters (recommended: up to %d).', mb_strlen($description), self::DESCRIPTION_MAX));
            } elseif (mb_strlen($description) < self::DESCRIPTION_MIN) {
                $findings[$id][] = self::issue('description_too_short', \sprintf('The description has %d characters (recommended: at least %d).', mb_strlen($description), self::DESCRIPTION_MIN));
            }

            $titles[$page['_root'].'|'.mb_strtolower($title)][] = $id;

            if ('' !== $description) {
                $descriptions[$page['_root'].'|'.mb_strtolower($description)][] = $id;
            }
        }

        foreach (['duplicate_title' => $titles, 'duplicate_description' => $descriptions] as $code => $groups) {
            foreach ($groups as $ids) {
                if (\count($ids) < 2) {
                    continue;
                }

                foreach ($ids as $id) {
                    $others = array_values(array_diff($ids, [$id]));
                    $findings[$id][] = self::issue($code, \sprintf('Same %s as page %s.', 'duplicate_title' === $code ? 'title' : 'description', implode(', ', $others)));
                }
            }
        }

        return $findings;
    }

    /**
     * @param array<int|string, mixed> $parents
     */
    private function rootOf(int $id, array $parents): int
    {
        $seen = [];

        while (isset($parents[$id]) && 0 !== (int) $parents[$id] && !isset($seen[$id])) {
            $seen[$id] = true;
            $id = (int) $parents[$id];
        }

        return $id;
    }

    /**
     * @return array{code: string, severity: string, message: string}
     */
    private static function issue(string $code, string $message): array
    {
        return ['code' => $code, 'severity' => self::ISSUES[$code], 'message' => $message];
    }

    private static function text(mixed $value): string
    {
        return trim(html_entity_decode(strip_tags(\is_scalar($value) ? (string) $value : ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
