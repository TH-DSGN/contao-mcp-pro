<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Node;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Reusable content blocks of terminal42/contao-node.
 */
final class NodeEntities
{
    public const BUNDLE = 'Terminal42NodeBundle';

    public const PACKAGE = 'terminal42/contao-node';

    public const TABLE = 'tl_node';

    /**
     * Terminal42\NodeBundle\Security\NodePermissions::USER_CAN_CREATE_ROOT_NODES.
     */
    private const CREATE_ROOT_NODES = 'contao_user.nodePermissions.root';

    public static function node(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::TABLE,
            label: 'node',
            module: 'nodes',
            listTool: 'node_list',
            getTool: 'node_get',
            listColumns: ['parent_id' => 'pid', 'name' => 'name', 'type' => 'type', 'alias' => 'alias', 'languages' => 'languages'],
            searchColumns: ['name', 'alias'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: [
                'type' => EntityFilter::equals('type', ['type' => 'string', 'enum' => ['content', 'folder']]),
                'parent_id' => EntityFilter::equals('pid', ['type' => 'integer', 'minimum' => 0, 'description' => 'Only direct children of this folder; 0 for the top level.']),
            ],
            orderBy: [['pid', 'ASC'], ['sorting', 'ASC'], ['id', 'ASC']],
            fieldSchema: [
                'name' => ['type' => 'string', 'description' => 'Name in the back end (required).'],
                'type' => ['type' => 'string', 'enum' => ['content', 'folder'], 'description' => '"content" (default for new nodes) holds content elements, "folder" groups nodes.'],
                'alias' => ['type' => 'string', 'description' => 'Optional, for the insert tag {{insert_node::alias}}.'],
                'languages' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Language codes, only as information for editors.'],
            ],
            createDefaults: ['type' => 'content'],
            counts: ['element_count' => ['table' => 'tl_content', 'ptable' => self::TABLE]],
        );
    }

    /**
     * Like in the back end, only folders have child nodes.
     *
     * @param array<string, mixed> $parent
     *
     * @throws ToolException
     */
    public static function requireFolder(array $parent): void
    {
        if ('folder' !== $parent['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Node %d is not a folder and cannot have child nodes.', (int) $parent['id']), 'Choose a node of type "folder" (node_list with the filter type) or the top level (0).');
        }
    }

    /**
     * @param \Closure(string): bool $isGranted
     *
     * @throws ToolException
     */
    public static function requireRootPermission(\Closure $isGranted): void
    {
        if (!$isGranted(self::CREATE_ROOT_NODES)) {
            throw new ToolException(ErrorCode::PermissionDenied, 'You may not place nodes at the top level.', 'Pass a folder you can access as parent_id (see node_list).');
        }
    }
}
