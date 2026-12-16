<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class PagesCreateTreeTool implements ToolInterface
{
    public const MAX_PAGES = 100;

    private const MAX_DEPTH = 8;

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'pages_create_tree';
    }

    public function getDescription(): string
    {
        return 'Creates a whole page tree (e.g. the structure of a new site) in one step: all pages are validated and saved together, if one fails nothing is saved and the error names the page. Run with dry_run first. Each page gets "fields" like in page_create and optional "children". Max. '.self::MAX_PAGES.' pages.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Parent page of the top level pages; 0 for a new website root.'],
                'position' => WriteSchema::position('pages (for the first top level page)'),
                'pages' => ['type' => 'array', 'minItems' => 1, 'items' => ['$ref' => '#/$defs/page']],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['parent_id', 'pages'],
            'additionalProperties' => false,
            '$defs' => [
                'page' => [
                    'type' => 'object',
                    'properties' => [
                        'fields' => WriteSchema::fields('tl_page', 'page_get', PageFields::SCHEMA),
                        'children' => ['type' => 'array', 'items' => ['$ref' => '#/$defs/page']],
                    ],
                    'required' => ['fields'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create page tree', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $parentId = (int) ($arguments['parent_id'] ?? 0);
        $pages = $arguments['pages'] ?? null;
        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        if (!\is_array($pages) || [] === $pages || !array_is_list($pages)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the pages as a list in "pages".');
        }

        $count = $this->count($pages, 1, 'pages');

        if ($count > self::MAX_PAGES) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Too many pages (%d), the limit is %d.', $count, self::MAX_PAGES), 'Split the tree into several calls.');
        }

        if ($parentId > 0) {
            $parent = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$parentId]);

            if (false === $parent || !$this->guard->canRead('tl_page', $parent)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $parentId), 'Call page_list to find the parent page.');
            }
        }

        $position = WriteSchema::positionArgument($arguments);

        $tree = $this->writer->batch($dryRun, fn (): array => $this->create($pages, $parentId, $position, 'pages', $context, $dryRun));

        return ['dry_run' => $dryRun, 'created' => $count, 'pages' => $tree, '_untrusted_fields' => ['pages']];
    }

    /**
     * @param list<mixed>                    $pages
     * @param array<string, int>|string|null $position
     *
     * @return list<array<string, mixed>>
     */
    private function create(array $pages, int $parentId, array|string|null $position, string $path, ToolContext $context, bool $dryRun): array
    {
        $created = [];
        $previous = null;

        foreach ($pages as $i => $page) {
            $pagePath = $path.'['.$i.']';
            $fields = PageFields::withDefaults(\is_array($page['fields'] ?? null) ? $page['fields'] : [], $parentId);

            try {
                $result = $this->writer->create('tl_page', ['pid' => $parentId], $fields, $context, $dryRun, null === $previous ? $position : ['after' => $previous]);
            } catch (ToolException $e) {
                throw new ToolException($e->errorCode, $pagePath.' ("'.(string) ($fields['title'] ?? '').'"): '.$e->getMessage(), $e->hint, [...$e->details, 'path' => $pagePath], $e);
            }

            $previous = $result->id;
            $children = \is_array($page['children'] ?? null) ? array_values($page['children']) : [];

            $created[] = [
                'id' => $result->id,
                'title' => (string) ($fields['title'] ?? ''),
                'alias' => $result->record['alias'] ?? null,
                'children' => [] === $children ? [] : $this->create($children, $result->id, null, $pagePath.'.children', $context, $dryRun),
            ];
        }

        return $created;
    }

    /**
     * @param array<mixed> $pages
     *
     * @throws ToolException
     */
    private function count(array $pages, int $depth, string $path): int
    {
        if ($depth > self::MAX_DEPTH) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The tree is deeper than %d levels (%s).', self::MAX_DEPTH, $path));
        }

        $count = 0;

        foreach ($pages as $i => $page) {
            if (!\is_array($page) || !\is_array($page['fields'] ?? null)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('%s[%s] needs a "fields" object.', $path, $i));
            }

            ++$count;

            if (\is_array($page['children'] ?? null)) {
                $count += $this->count($page['children'], $depth + 1, $path.'['.$i.'].children');
            }
        }

        return $count;
    }
}
