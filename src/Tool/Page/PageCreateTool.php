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

final class PageCreateTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'page_create';
    }

    public function getDescription(): string
    {
        return 'Creates a page (tl_page) below a parent page, like the back end form: the alias is generated from the title if omitted, and Contao adds the first article if the page layout has a main column. New pages are unpublished unless "published" is true. Find the parent with page_list; use pages_create_tree for several pages; add content with content_create. A dry run does not show records that Contao adds after saving (e.g. the first article).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Parent page ID; 0 creates a website root (type "root").'],
                'position' => WriteSchema::position('pages'),
                'fields' => WriteSchema::fields('tl_page', 'page_get', PageFields::SCHEMA),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['parent_id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create page', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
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
        $fields = PageFields::withDefaults(WriteSchema::fieldsArgument($arguments), $parentId);
        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        if ($parentId > 0) {
            $parent = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$parentId]);

            if (false === $parent || !$this->guard->canRead('tl_page', $parent)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $parentId), 'Call page_list to find the parent page.');
            }
        }

        $result = $this->writer->create('tl_page', ['pid' => $parentId], $fields, $context, $dryRun, WriteSchema::positionArgument($arguments));
        $response = WriteSchema::response($result);

        if (!$dryRun) {
            $response['articles'] = array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'column' => (string) $row['inColumn']],
                $this->connection->fetchAllAssociative('SELECT id, title, inColumn FROM tl_article WHERE pid = ? ORDER BY sorting', [$result->id]),
            );

            $response['_untrusted_fields'][] = 'articles';
        }

        return $response;
    }
}
