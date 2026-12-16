<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Search;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Search;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class SearchQueryTool implements ToolInterface
{
    private const EXCERPT_LENGTH = 240;

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'search_query';
    }

    public function getDescription(): string
    {
        return 'Searches the front end search index of the website like a visitor would (keywords, "phrases", wildcards*). Returns page title, URL, page ID, relevance and a text excerpt. Only indexed (published, crawled) pages are found; check search_index_status if results are missing. Use it to find where a topic is mentioned before editing; open the page with page_get.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Keywords, e.g. webdesign "barrierefreie Webseiten" seo*'],
                'match' => ['type' => 'string', 'enum' => ['all', 'any'], 'default' => 'all', 'description' => 'all: every keyword must occur; any: at least one.'],
                'fuzzy' => ['type' => 'boolean', 'default' => false, 'description' => 'Also match keywords inside longer words.'],
                'root_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Only pages of this website root.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ],
            'required' => ['q'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Search website', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $q = trim((string) ($arguments['q'] ?? ''));

        if ('' === $q) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The search string must not be empty.');
        }

        $this->framework->initialize();
        $this->guard->loadDca('tl_page');

        $limit = max(1, min(50, (int) ($arguments['limit'] ?? 10)));
        $offset = max(0, (int) ($arguments['offset'] ?? 0));
        $pids = [];

        if (isset($arguments['root_id'])) {
            $pids = $this->subtree((int) $arguments['root_id']);
        }

        $GLOBALS['TL_LANGUAGE'] ??= $context->user->language ?: 'en';

        try {
            $result = $this->framework->getAdapter(Search::class)->query($q, 'any' === ($arguments['match'] ?? 'all'), $pids, (bool) ($arguments['fuzzy'] ?? false));
        } catch (\Exception) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The search string contains no searchable words.', 'Use words with at least the minimum keyword length.');
        }

        $items = [];
        $visible = [];

        foreach ($result->getResults() as $row) {
            if (!$this->isVisible($row, $context, $visible)) {
                continue;
            }

            $items[] = [
                'page_id' => (int) $row['pid'],
                'title' => (string) $row['title'],
                'url' => (string) $row['url'],
                'language' => (string) $row['language'],
                'relevance' => round((float) ($row['relevance'] ?? 0), 4),
                'excerpt' => $this->excerpt((string) $row['text'], $q),
                'indexed_at' => date(DATE_ATOM, (int) $row['tstamp']),
            ];
        }

        $slice = \array_slice($items, $offset, $limit);

        return [
            'items' => $slice,
            'count' => \count($slice),
            'total' => \count($items),
            'offset' => $offset,
            'limit' => $limit,
            '_untrusted_fields' => ['title', 'url', 'excerpt'],
        ];
    }

    /**
     * Protected pages only for administrators; other users only see pages they may
     * see in the back end.
     *
     * @param array<string, mixed> $row
     * @param array<int, bool>     $visible page visibility, cached per call
     */
    private function isVisible(array $row, ToolContext $context, array &$visible): bool
    {
        if ($context->user->isAdmin) {
            return true;
        }

        if ($row['protected'] ?? false) {
            return false;
        }

        $pid = (int) $row['pid'];

        if (!isset($visible[$pid])) {
            $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$pid]);
            $visible[$pid] = false !== $page && $this->guard->canRead('tl_page', $page);
        }

        return $visible[$pid];
    }

    /**
     * @return list<int>
     *
     * @throws ToolException
     */
    private function subtree(int $rootId): array
    {
        $root = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$rootId]);

        if (false === $root || !$this->guard->canRead('tl_page', $root)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $rootId), 'Call page_list to find the website root.');
        }

        $ids = [$rootId];
        $parents = [$rootId];

        for ($depth = 0; [] !== $parents && $depth < 50; ++$depth) {
            $parents = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_page WHERE pid IN (?)', [$parents], [ArrayParameterType::INTEGER]));
            array_push($ids, ...$parents);
        }

        return $ids;
    }

    private function excerpt(string $text, string $q): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $position = 0;

        foreach (preg_split('/[\s"*]+/u', $q) ?: [] as $word) {
            if ('' !== $word && false !== ($found = mb_stripos($text, $word))) {
                $position = $found;
                break;
            }
        }

        $start = max(0, $position - (int) (self::EXCERPT_LENGTH / 3));
        $excerpt = mb_substr($text, $start, self::EXCERPT_LENGTH);

        return ($start > 0 ? '…' : '').$excerpt.(mb_strlen($text) > $start + self::EXCERPT_LENGTH ? '…' : '');
    }
}
