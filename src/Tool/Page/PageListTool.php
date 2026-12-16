<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class PageListTool implements ToolInterface
{
    private const UNTRUSTED_FIELDS = ['title', 'alias', 'page_title', 'description'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'page_list';
    }

    public function getDescription(): string
    {
        return 'Lists the site structure (tl_page) as a flat list in tree order: each item has its parent (pid) and depth. Only pages the user may see in the back end are returned (page mounts apply). Use root_id to list one subtree. Call page_get for all details of a single page; use site_info first to learn about the installation.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'root_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only list this page and its descendants.'],
                ...ListArguments::schemaProperties(
                    'title, alias, page title and description',
                    [
                        'type' => ['type' => 'string', 'description' => 'Page type, e.g. root, regular, redirect, forward, error_404.'],
                        'published' => ['type' => 'boolean'],
                        'hide' => ['type' => 'boolean', 'description' => 'Hidden from navigation.'],
                    ],
                ),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List pages', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $list = ListArguments::fromArguments($arguments);
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_page ORDER BY pid, sorting, id');

        $children = [];

        foreach ($rows as $row) {
            $children[(int) $row['pid']][] = $row;
        }

        $rootId = isset($arguments['root_id']) ? (int) $arguments['root_id'] : null;

        if (null !== $rootId) {
            $start = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['id'] === $rootId));

            if ([] === $start || !$this->guard->canRead('tl_page', $start[0])) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $rootId), 'Call page_list without root_id to see the pages you can access.');
            }

            $ordered = $this->walk($start, $children, 0);
        } else {
            $ordered = $this->walk($children[0] ?? [], $children, 0);
        }

        $items = [];

        foreach ($ordered as [$row, $depth]) {
            if (!$this->matchesFilters($row, $list) || !$this->guard->canRead('tl_page', $row)) {
                continue;
            }

            $items[] = $this->format($row, $depth);
        }

        return [...$list->paginate($items), '_untrusted_fields' => self::UNTRUSTED_FIELDS];
    }

    /**
     * Depth-first walk in back end order.
     *
     * @param list<array<string, mixed>>             $nodes
     * @param array<int, list<array<string, mixed>>> $children
     *
     * @return list<array{0: array<string, mixed>, 1: int}>
     */
    private function walk(array $nodes, array $children, int $depth): array
    {
        $result = [];

        foreach ($nodes as $node) {
            $result[] = [$node, $depth];

            if ($depth < 50) {
                array_push($result, ...$this->walk($children[(int) $node['id']] ?? [], $children, $depth + 1));
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matchesFilters(array $row, ListArguments $list): bool
    {
        $filters = $list->filters;

        if (isset($filters['type']) && $row['type'] !== $filters['type']) {
            return false;
        }

        if (isset($filters['published']) && (bool) $row['published'] !== (bool) $filters['published']) {
            return false;
        }

        if (isset($filters['hide']) && (bool) $row['hide'] !== (bool) $filters['hide']) {
            return false;
        }

        return $list->matchesUpdated((int) $row['tstamp'])
            && $list->matchesQuery([(string) $row['title'], (string) $row['alias'], (string) ($row['pageTitle'] ?? ''), (string) ($row['description'] ?? '')]);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function format(array $row, int $depth): array
    {
        $item = [
            'id' => (int) $row['id'],
            'pid' => (int) $row['pid'],
            'depth' => $depth,
            'title' => (string) $row['title'],
            'alias' => (string) $row['alias'],
            'type' => (string) $row['type'],
            'published' => (bool) $row['published'],
            'hide' => (bool) $row['hide'],
            'start' => self::date($row['start'] ?? ''),
            'stop' => self::date($row['stop'] ?? ''),
            'page_title' => (string) ($row['pageTitle'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'updated_at' => self::date($row['tstamp']),
        ];

        if ('root' === $row['type']) {
            $item['dns'] = (string) ($row['dns'] ?? '');
            $item['language'] = (string) ($row['language'] ?? '');
            $item['fallback'] = (bool) ($row['fallback'] ?? false);
        }

        return $item;
    }

    private static function date(mixed $timestamp): string|null
    {
        if ('' === $timestamp || null === $timestamp || 0 === (int) $timestamp) {
            return null;
        }

        return date(DATE_ATOM, (int) $timestamp);
    }
}
