<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Article;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ArticleDeleteTool implements ToolInterface
{
    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'article_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes an article with all its content elements. Everything is stored in the back end undo list ("Restore"). Run with dry_run first to see what would be deleted. If other records, insert tags or files point to it, it is refused with blocked_by_usage: name the usages to the user and ask before changing anything.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Article ID.'],
                'dry_run' => WriteSchema::DRY_RUN,
                'ignore_references' => WriteSchema::IGNORE_REFERENCES,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Delete article', readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->loadDca('tl_article');
        $this->guard->denyUnlessModule('article');

        return WriteSchema::response($this->writer->delete('tl_article', (int) ($arguments['id'] ?? 0), $context, (bool) ($arguments['dry_run'] ?? false), (bool) ($arguments['ignore_references'] ?? false)));
    }
}
