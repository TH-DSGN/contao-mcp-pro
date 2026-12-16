<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ContentListTool implements ToolInterface
{
    private const UNTRUSTED_FIELDS = ['headline', 'excerpt'];

    private const EXCERPT_LENGTH = 160;

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly ContentParents $parents,
    ) {
    }

    public function getName(): string
    {
        return 'content_list';
    }

    public function getDescription(): string
    {
        return 'Lists the content elements (tl_content) of one parent in back end order: type, headline, a short text excerpt and whether they are published. The parent is usually an article (ptable tl_article, pid = article ID from article_list); news, events and nested elements (ptable tl_content) work the same way. Call content_get for all fields of an element.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'pid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the parent record, e.g. the article ID.'],
                'ptable' => ['type' => 'string', 'enum' => ContentParents::TABLES, 'default' => 'tl_article', 'description' => 'Parent table.'],
                ...ListArguments::schemaProperties(
                    'headline and text',
                    [
                        'type' => ['type' => 'string', 'description' => 'Element type, e.g. text, headline, image, html.'],
                        'published' => ['type' => 'boolean'],
                    ],
                ),
            ],
            'required' => ['pid'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List content elements', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $ptable = \is_string($arguments['ptable'] ?? null) ? $arguments['ptable'] : 'tl_article';
        $pid = (int) ($arguments['pid'] ?? 0);

        $this->parents->prepare($ptable);
        $this->parents->fetchReadable($ptable, $pid);

        $list = ListArguments::fromArguments($arguments);
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_content WHERE pid = ? AND ptable = ? ORDER BY sorting, id', [$pid, $ptable]);

        $children = [];

        foreach ($this->connection->fetchAllAssociative("SELECT pid, COUNT(*) AS n FROM tl_content WHERE ptable = 'tl_content' GROUP BY pid") as $count) {
            $children[(int) $count['pid']] = (int) $count['n'];
        }

        $items = [];

        foreach ($rows as $row) {
            $headline = self::headline($row['headline'] ?? null);
            $excerpt = self::excerpt($row);

            if (!$this->matches($row, $list, $headline, $excerpt) || !$this->guard->canRead('tl_content', $row)) {
                continue;
            }

            $items[] = [
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'headline' => $headline,
                'excerpt' => $excerpt,
                'published' => !$row['invisible'],
                'start' => RecordPresenter::isoDate($row['start'] ?? null),
                'stop' => RecordPresenter::isoDate($row['stop'] ?? null),
                'child_count' => $children[(int) $row['id']] ?? 0,
                'updated_at' => RecordPresenter::isoDate($row['tstamp']),
            ];
        }

        return [...$list->paginate($items), '_untrusted_fields' => self::UNTRUSTED_FIELDS];
    }

    public static function headline(mixed $value): string
    {
        $data = StringUtil::deserialize($value);

        if (\is_array($data)) {
            return (string) ($data['value'] ?? '');
        }

        return \is_string($value) ? $value : '';
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function excerpt(array $row): string
    {
        foreach (['text', 'html', 'code'] as $field) {
            if (!\is_string($row[$field] ?? null) || '' === trim($row[$field])) {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($row[$field]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

            return mb_strlen($text) > self::EXCERPT_LENGTH ? mb_substr($text, 0, self::EXCERPT_LENGTH - 1).'…' : $text;
        }

        return '';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matches(array $row, ListArguments $list, string $headline, string $excerpt): bool
    {
        $filters = $list->filters;

        if (isset($filters['type']) && $row['type'] !== $filters['type']) {
            return false;
        }

        if (isset($filters['published']) && !$row['invisible'] !== (bool) $filters['published']) {
            return false;
        }

        return $list->matchesUpdated((int) $row['tstamp'])
            && $list->matchesQuery([$headline, $excerpt, \is_string($row['text'] ?? null) ? strip_tags($row['text']) : null]);
    }
}
