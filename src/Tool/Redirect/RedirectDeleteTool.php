<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Redirect;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class RedirectDeleteTool implements ToolInterface
{
    public function __construct(private readonly RedirectStore $store)
    {
    }

    public function getName(): string
    {
        return 'redirect_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a redirect (URL rewrite or redirect page). Stored in the back end undo list ("Restore"). Old links then lead to a 404 page; to keep them working, point the redirect elsewhere with redirect_update instead. Run with dry_run first.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'string', 'description' => 'Redirect ID from redirect_list.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Delete redirect', readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        return WriteSchema::response($this->store->delete((string) ($arguments['id'] ?? ''), $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
