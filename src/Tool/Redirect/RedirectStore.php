<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RequestStack;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\Support\PagePaths;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

/**
 * Redirects in one shape, stored either as URL rewrites of
 * terminal42/contao-url-rewrite (tl_url_rewrite) or as redirect pages in the site
 * structure (tl_page, type "redirect"). IDs carry the kind: "url_rewrite:5", "page:12".
 */
class RedirectStore
{
    public const BUNDLE = 'Terminal42UrlRewriteBundle';

    public const REWRITE = 'url_rewrite';

    public const PAGE = 'page';

    public const REWRITE_CODES = [301, 302, 303, 307, 410];

    public const PAGE_CODES = [301, 303];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
        private readonly Extensions $extensions,
        private readonly PagePaths $paths,
        private readonly RequestStack|null $requestStack = null,
    ) {
    }

    /**
     * Where new redirects go: URL rewrites if the bundle is installed and managed in
     * the back end, otherwise redirect pages.
     */
    public function defaultKind(): string
    {
        if (!$this->extensions->has(self::BUNDLE)) {
            return self::PAGE;
        }

        $this->guard->loadDca('tl_url_rewrite');

        return isset($GLOBALS['TL_DCA']['tl_url_rewrite']['fields']) ? self::REWRITE : self::PAGE;
    }

    /**
     * Kinds the user may manage; throws if none.
     *
     * @return list<string>
     */
    public function accessibleKinds(): array
    {
        $kinds = [];

        if (self::REWRITE === $this->defaultKind() && $this->guard->canAccessModule('url_rewrites')) {
            $kinds[] = self::REWRITE;
        }

        $this->guard->loadDca('tl_page');

        if ($this->guard->canAccessModule('page')) {
            $kinds[] = self::PAGE;
        }

        if ([] === $kinds) {
            throw new ToolException(ErrorCode::PermissionDenied, 'You may not manage redirects.', 'Redirects need access to the "URL rewrites" or the "Pages" module.');
        }

        return $kinds;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $items = [];
        $kinds = $this->accessibleKinds();

        if (\in_array(self::REWRITE, $kinds, true)) {
            foreach ($this->guard->filterReadable('tl_url_rewrite', $this->connection->fetchAllAssociative('SELECT * FROM tl_url_rewrite ORDER BY priority DESC, id')) as $row) {
                $items[] = $this->fromRewrite($row);
            }
        }

        if (\in_array(self::PAGE, $kinds, true)) {
            foreach ($this->guard->filterReadable('tl_page', $this->connection->fetchAllAssociative("SELECT * FROM tl_page WHERE type = 'redirect' ORDER BY id")) as $row) {
                $items[] = $this->fromPage($row);
            }
        }

        return $items;
    }

    /**
     * Domains of the websites in this installation (lowercase, without empty
     * entries): absolute targets on these domains stay inside the site.
     *
     * @return list<string>
     */
    public function siteHosts(): array
    {
        $hosts = array_map(static fn (mixed $dns): string => strtolower(trim((string) $dns)), $this->connection->fetchFirstColumn("SELECT dns FROM tl_page WHERE type = 'root'"));

        // A website without a domain answers on every domain, e.g. the one of this request
        if (\in_array('', $hosts, true) && null !== ($request = $this->requestStack?->getMainRequest())) {
            $hosts[] = strtolower($request->getHost());
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    /**
     * @return array{0: string, 1: array<string, mixed>} the kind and the stored row
     */
    public function find(string $id): array
    {
        [$kind, $number] = $this->parseId($id);

        if (!\in_array($kind, $this->accessibleKinds(), true)) {
            throw $this->notFound($id);
        }

        $table = self::REWRITE === $kind ? 'tl_url_rewrite' : 'tl_page';
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $table), [$number]);

        if (false === $row || (self::PAGE === $kind && 'redirect' !== $row['type']) || !$this->guard->canRead($table, $row)) {
            throw $this->notFound($id);
        }

        return [$kind, $row];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function present(string $kind, array $row): array
    {
        return self::REWRITE === $kind ? $this->fromRewrite($row) : $this->fromPage($row, true);
    }

    /**
     * @param array<string, mixed> $input source, target, target_page_id, status_code, active, name, hosts, parent_id
     */
    public function create(array $input, ToolContext $context, bool $dryRun): WriteResult
    {
        $kind = $this->defaultKind();

        if (!\in_array($kind, $this->accessibleKinds(), true)) {
            throw new ToolException(ErrorCode::PermissionDenied, 'You may not create redirects.', self::REWRITE === $kind ? 'URL rewrites need access to the "URL rewrites" module.' : 'Redirect pages need access to the "Pages" module.');
        }

        if (self::REWRITE === $kind) {
            return $this->writer->create(
                'tl_url_rewrite',
                [],
                [
                    'name' => (string) ($input['name'] ?? self::normalizePath((string) $input['source'])),
                    'responseCode' => 301,
                    ...$this->rewriteValues($input),
                ],
                $context,
                $dryRun,
            );
        }

        $parent = (int) ($input['parent_id'] ?? 0);

        if ($parent < 1) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Without terminal42/contao-url-rewrite, redirects are redirect pages and need a "parent_id".', 'Pass the ID of the page the redirect page goes below (see page_list); its URL prefix and suffix apply.');
        }

        return $this->writer->create(
            'tl_page',
            ['pid' => $parent],
            [
                'type' => 'redirect',
                'title' => (string) ($input['name'] ?? self::normalizePath((string) $input['source'])),
                'hide' => true,
                'sitemap' => 'map_never',
                'published' => true,
                'redirect' => 'permanent',
                ...$this->pageValues($input, $parent),
            ],
            $context,
            $dryRun,
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    public function update(string $id, array $input, ToolContext $context, bool $dryRun): WriteResult
    {
        [$kind, $row] = $this->find($id);

        if (self::REWRITE === $kind) {
            $values = $this->rewriteValues($input);

            if (isset($input['name'])) {
                $values['name'] = (string) $input['name'];
            }

            return $this->writer->update('tl_url_rewrite', (int) $row['id'], $values, $context, $dryRun);
        }

        if (isset($input['hosts'])) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Redirect pages use the domain of their website; "hosts" only applies to URL rewrites.');
        }

        $values = $this->pageValues($input, (int) $row['pid']);

        if (isset($input['name'])) {
            $values['title'] = (string) $input['name'];
        }

        return $this->writer->update('tl_page', (int) $row['id'], $values, $context, $dryRun);
    }

    public function delete(string $id, ToolContext $context, bool $dryRun): WriteResult
    {
        [$kind, $row] = $this->find($id);

        // Contao deletes the subpages of a page as well
        if (self::PAGE === $kind && false !== $this->connection->fetchOne('SELECT id FROM tl_page WHERE pid = ? LIMIT 1', [(int) $row['id']])) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Redirect %s has subpages, which would be deleted as well.', $id), 'Move or delete the subpages in the site structure first.');
        }

        return $this->writer->delete(self::REWRITE === $kind ? 'tl_url_rewrite' : 'tl_page', (int) $row['id'], $context, $dryRun);
    }

    public static function id(string $kind, int $id): string
    {
        return $kind.':'.$id;
    }

    public static function normalizePath(string $path): string
    {
        $path = trim($path);

        if (preg_match('#^https?://#i', $path)) {
            $path = (string) (parse_url($path, PHP_URL_PATH) ?? '/');
        }

        return '/'.ltrim($path, '/');
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function rewriteValues(array $input): array
    {
        $values = [];

        if (isset($input['source'])) {
            $values['requestPath'] = self::normalizePath((string) $input['source']);
        }

        if (\array_key_exists('hosts', $input)) {
            $values['requestHosts'] = array_values(array_map('strval', (array) $input['hosts']));
        }

        if (isset($input['status_code'])) {
            $code = (int) $input['status_code'];

            if (!\in_array($code, self::REWRITE_CODES, true)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('URL rewrites support the status codes %s.', implode(', ', self::REWRITE_CODES)));
            }

            $values['responseCode'] = $code;
        }

        $target = $this->target($input);

        if (null !== $target) {
            $values['responseUri'] = $target;
        }

        if (isset($input['active'])) {
            $values['inactive'] = !$input['active'];
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function pageValues(array $input, int $parent): array
    {
        $values = [];

        if (isset($input['source'])) {
            $values['alias'] = $this->aliasFor((string) $input['source'], $parent);
        }

        if (isset($input['status_code'])) {
            $code = (int) $input['status_code'];

            if (!\in_array($code, self::PAGE_CODES, true)) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Redirect pages answer with 301 (permanent) or 303 (temporary).', 'Install terminal42/contao-url-rewrite for other status codes.');
            }

            $values['redirect'] = 301 === $code ? 'permanent' : 'temporary';
        }

        $target = $this->target($input);

        if (null !== $target) {
            $values['url'] = $target;
        }

        if (isset($input['active'])) {
            $values['published'] = (bool) $input['active'];
        }

        return $values;
    }

    /**
     * The alias that gives a redirect page below $parent the requested path: the path
     * without the URL prefix and suffix of the website.
     */
    private function aliasFor(string $source, int $parent): string
    {
        $path = ltrim(self::normalizePath($source), '/');
        $affixes = $this->paths->affixes($parent) ?? ['prefix' => '', 'suffix' => ''];

        if ('' !== $affixes['prefix'] && str_starts_with($path, $affixes['prefix'].'/')) {
            $path = substr($path, \strlen($affixes['prefix']) + 1);
        }

        if ('' !== $affixes['suffix'] && str_ends_with($path, $affixes['suffix'])) {
            $path = substr($path, 0, -\strlen($affixes['suffix']));
        }

        if ('' === $path) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The source path must not be the start page.');
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function target(array $input): string|null
    {
        if (isset($input['target_page_id'])) {
            return '{{link_url::'.(int) $input['target_page_id'].'}}';
        }

        return isset($input['target']) ? trim((string) $input['target']) : null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function fromRewrite(array $row): array
    {
        $hosts = StringUtil::deserialize($row['requestHosts'] ?? null, true);
        $requirements = StringUtil::deserialize($row['requestRequirements'] ?? null, true);
        $conditional = StringUtil::deserialize($row['conditionalResponseUri'] ?? null, true);

        return [
            'id' => self::id(self::REWRITE, (int) $row['id']),
            'kind' => self::REWRITE,
            'name' => (string) $row['name'],
            'source' => (string) $row['requestPath'],
            'hosts' => array_values(array_filter(array_map('strval', $hosts))),
            'target' => (string) ($row['responseUri'] ?? ''),
            'status_code' => (int) $row['responseCode'],
            'active' => !$row['inactive'],
            'priority' => (int) $row['priority'],
            'has_conditions' => '' !== trim((string) ($row['requestCondition'] ?? '')) || [] !== array_filter($requirements) || [] !== array_filter($conditional),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function fromPage(array $row, bool $fresh = false): array
    {
        $path = $this->paths->of((int) $row['id'], $fresh);

        return [
            'id' => self::id(self::PAGE, (int) $row['id']),
            'kind' => self::PAGE,
            'name' => (string) $row['title'],
            'source' => $path['path'] ?? null,
            'hosts' => null !== $path && '' !== $path['host'] ? [$path['host']] : [],
            'target' => (string) $row['url'],
            'status_code' => 'temporary' === $row['redirect'] ? 303 : 301,
            'active' => (bool) $row['published'],
            'parent_id' => (int) $row['pid'],
        ];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function parseId(string $id): array
    {
        if (!preg_match('/^(url_rewrite|page):(\d+)$/', $id, $match)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Invalid redirect ID "%s".', $id), 'Use an ID from redirect_list, e.g. "url_rewrite:5" or "page:12".');
        }

        return [$match[1], (int) $match[2]];
    }

    private function notFound(string $id): ToolException
    {
        return new ToolException(ErrorCode::NotFound, \sprintf('Redirect %s does not exist or is not visible to you.', $id), 'Call redirect_list to see the redirects you can access.');
    }
}
