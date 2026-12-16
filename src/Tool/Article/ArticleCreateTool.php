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

final class ArticleCreateTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'article_create';
    }

    public function getDescription(): string
    {
        return 'Creates an article on a page (tl_article). New articles are unpublished unless "published" is true; the column defaults to "main". Find the page with page_list and existing articles with article_list; add elements with content_create or content_create_tree.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
                'position' => WriteSchema::position('articles of the page'),
                'fields' => WriteSchema::fields('tl_article', 'article_get', ArticleFields::SCHEMA),
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['page_id', 'fields'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Create article', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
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

        $pageId = (int) ($arguments['page_id'] ?? 0);
        $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$pageId]);

        if (false === $page || !$this->guard->canRead('tl_page', $page)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $pageId), 'Call page_list to find the page.');
        }

        $fields = WriteSchema::fieldsArgument($arguments);
        $fields['inColumn'] ??= 'main';

        return WriteSchema::response($this->writer->create('tl_article', ['pid' => $pageId], $fields, $context, (bool) ($arguments['dry_run'] ?? false), WriteSchema::positionArgument($arguments)));
    }
}
