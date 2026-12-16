<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ContentGetTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly ContentParents $parents,
        private readonly RecordPresenter $presenter,
    ) {
    }

    public function getName(): string
    {
        return 'content_get';
    }

    public function getDescription(): string
    {
        return 'Returns all fields of one content element (tl_content) that are relevant for its element type, using Contao\'s field names. File references come as UUID plus path. Find the ID with content_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Content element ID.'],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get content element', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_content WHERE id = ?', [$id]);
        $notFound = new ToolException(ErrorCode::NotFound, \sprintf('Content element %d does not exist or is not visible to you.', $id), 'Call content_list to see the elements of an article.');

        if (false === $row) {
            throw $notFound;
        }

        $this->parents->prepare((string) $row['ptable']);

        if (!$this->guard->canRead('tl_content', $row)) {
            throw $notFound;
        }

        [$record, $untrusted] = $this->presenter->present('tl_content', $row);

        return [...$record, '_untrusted_fields' => $untrusted];
    }
}
