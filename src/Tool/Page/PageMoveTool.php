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

final class PageMoveTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'page_move';
    }

    public function getDescription(): string
    {
        return 'Moves a page (with its subpages) to another parent page and/or position, e.g. to reorder the navigation. A page cannot be moved into its own subtree. Find IDs with page_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
                'parent_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'New parent page; omit to only change the position.'],
                'position' => WriteSchema::position('pages'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Move page', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $core = [];

        if (isset($arguments['parent_id'])) {
            $parentId = (int) $arguments['parent_id'];
            $parent = $parentId > 0 ? $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$parentId]) : null;

            if (false === $parent || (null !== $parent && !$this->guard->canRead('tl_page', $parent))) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $parentId), 'Call page_list to find the new parent page.');
            }

            $core['pid'] = $parentId;
        }

        return WriteSchema::response($this->writer->move('tl_page', (int) ($arguments['id'] ?? 0), $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }
}
