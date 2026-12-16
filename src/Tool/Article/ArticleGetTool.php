<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Article;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ArticleGetTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordPresenter $presenter,
    ) {
    }

    public function getName(): string
    {
        return 'article_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one article (tl_article) using Contao\'s field names, plus its page and the number of content elements. Find the ID with article_list; list the content elements with content_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Article ID.'],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get article', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_article');
        $this->guard->denyUnlessModule('article');

        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_article WHERE id = ?', [$id]);

        if (false === $row || !$this->guard->canRead('tl_article', $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Article %d does not exist or is not visible to you.', $id), 'Call article_list to see the articles you can access.');
        }

        [$record, $untrusted] = $this->presenter->present('tl_article', $row);
        $page = $this->connection->fetchAssociative('SELECT id, title FROM tl_page WHERE id = ?', [(int) $row['pid']]);

        return [
            ...$record,
            'page' => false === $page ? null : ['id' => (int) $page['id'], 'title' => (string) $page['title']],
            'content_count' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_content WHERE pid = ? AND ptable = 'tl_article'", [$id]),
            '_untrusted_fields' => [...$untrusted, 'page'],
        ];
    }
}
