<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Article;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ArticleListTool implements ToolInterface
{
    private const UNTRUSTED_FIELDS = ['title', 'alias'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'article_list';
    }

    public function getDescription(): string
    {
        return 'Lists articles (tl_article), usually of one page (page_id), in back end order with their layout column and number of content elements. Only articles the user may see in the back end are returned. Find pages with page_list first; call article_get for details and content_list for the content elements of an article.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only articles of this page.'],
                ...ListArguments::schemaProperties(
                    'title and alias',
                    [
                        'published' => ['type' => 'boolean'],
                        'in_column' => ['type' => 'string', 'description' => 'Layout column, e.g. main, left, right, header, footer.'],
                    ],
                ),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List articles', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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

        $list = ListArguments::fromArguments($arguments);
        $pageId = isset($arguments['page_id']) ? (int) $arguments['page_id'] : null;

        if (null !== $pageId) {
            $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$pageId]);

            if (false === $page || !$this->guard->canRead('tl_page', $page)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $pageId), 'Call page_list to find the page.');
            }

            $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_article WHERE pid = ? ORDER BY sorting, id', [$pageId]);
        } else {
            $rows = $this->connection->fetchAllAssociative('SELECT * FROM tl_article ORDER BY pid, sorting, id');
        }

        $counts = [];

        foreach ($this->connection->fetchAllAssociative("SELECT pid, COUNT(*) AS n FROM tl_content WHERE ptable = 'tl_article' GROUP BY pid") as $count) {
            $counts[(int) $count['pid']] = (int) $count['n'];
        }

        $items = [];

        foreach ($rows as $row) {
            if (!$this->matches($row, $list) || !$this->guard->canRead('tl_article', $row)) {
                continue;
            }

            $items[] = [
                'id' => (int) $row['id'],
                'pid' => (int) $row['pid'],
                'title' => (string) $row['title'],
                'alias' => (string) $row['alias'],
                'in_column' => (string) $row['inColumn'],
                'published' => (bool) $row['published'],
                'start' => RecordPresenter::isoDate($row['start'] ?? null),
                'stop' => RecordPresenter::isoDate($row['stop'] ?? null),
                'content_count' => $counts[(int) $row['id']] ?? 0,
                'updated_at' => RecordPresenter::isoDate($row['tstamp']),
            ];
        }

        return [...$list->paginate($items), '_untrusted_fields' => self::UNTRUSTED_FIELDS];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matches(array $row, ListArguments $list): bool
    {
        $filters = $list->filters;

        if (isset($filters['published']) && (bool) $row['published'] !== (bool) $filters['published']) {
            return false;
        }

        if (isset($filters['in_column']) && $row['inColumn'] !== $filters['in_column']) {
            return false;
        }

        return $list->matchesUpdated((int) $row['tstamp'])
            && $list->matchesQuery([(string) $row['title'], (string) $row['alias']]);
    }
}
