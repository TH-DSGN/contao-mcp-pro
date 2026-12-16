<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class PageGetTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly RecordPresenter $presenter,
    ) {
    }

    public function getName(): string
    {
        return 'page_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one page (tl_page) that are relevant for its page type, using Contao\'s field names, plus the path of parent pages and the number of articles. Find the ID with page_list first; list the articles with article_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page ID.'],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get page', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $id = (int) ($arguments['id'] ?? 0);
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$id]);

        if (false === $row || !$this->guard->canRead('tl_page', $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $id), 'Call page_list to see the pages you can access.');
        }

        [$record, $untrusted] = $this->presenter->present('tl_page', $row);

        return [
            ...$record,
            'path' => $this->path((int) $row['pid']),
            'article_count' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_article WHERE pid = ?', [$id]),
            '_untrusted_fields' => [...$untrusted, 'path'],
        ];
    }

    /**
     * Parent pages from the root down, as far as the user may see them.
     *
     * @return list<array{id: int, title: string, type: string}>
     */
    private function path(int $pid): array
    {
        $path = [];

        for ($i = 0; $pid > 0 && $i < 50; ++$i) {
            $parent = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$pid]);

            if (false === $parent) {
                break;
            }

            if ($this->guard->canRead('tl_page', $parent)) {
                array_unshift($path, ['id' => (int) $parent['id'], 'title' => (string) $parent['title'], 'type' => (string) $parent['type']]);
            }

            $pid = (int) $parent['pid'];
        }

        return $path;
    }
}
