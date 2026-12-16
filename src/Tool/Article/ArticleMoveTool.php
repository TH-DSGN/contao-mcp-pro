<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Article;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ArticleMoveTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'article_move';
    }

    public function getDescription(): string
    {
        return 'Moves an article to another page and/or position (order of the articles on the page). Find IDs with article_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Article ID.'],
                'page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'New page; omit to only change the position.'],
                'position' => WriteSchema::position('articles of the page'),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Move article', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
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

        $core = [];

        if (isset($arguments['page_id'])) {
            $pageId = (int) $arguments['page_id'];
            $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$pageId]);

            if (false === $page || !$this->guard->canRead('tl_page', $page)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $pageId), 'Call page_list to find the page.');
            }

            $core['pid'] = $pageId;
        }

        return WriteSchema::response($this->writer->move('tl_article', (int) ($arguments['id'] ?? 0), $core, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }
}
