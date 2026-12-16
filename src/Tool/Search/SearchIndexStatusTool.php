<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Search;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class SearchIndexStatusTool implements ToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly bool $defaultIndexerEnabled,
    ) {
    }

    public function getName(): string
    {
        return 'search_index_status';
    }

    public function getDescription(): string
    {
        return 'Shows the state of the front end search index: whether indexing is enabled, how many documents and terms are indexed per language, and when the index was last updated. Use it when search_query misses pages; the index is filled by the crawler (contao:crawl) or by visits to published pages.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Search index status', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $languages = [];

        foreach ($this->connection->fetchAllAssociative('SELECT language, COUNT(*) AS documents, MAX(tstamp) AS last FROM tl_search GROUP BY language ORDER BY language') as $row) {
            $languages[] = [
                'language' => (string) $row['language'],
                'documents' => (int) $row['documents'],
                'last_indexed_at' => $row['last'] ? date(DATE_ATOM, (int) $row['last']) : null,
            ];
        }

        $last = $this->connection->fetchOne('SELECT MAX(tstamp) FROM tl_search');

        return [
            'indexer_enabled' => $this->defaultIndexerEnabled,
            'documents' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_search'),
            'protected_documents' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_search WHERE protected = 1'),
            'terms' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_search_term'),
            'last_indexed_at' => $last ? date(DATE_ATOM, (int) $last) : null,
            'languages' => $languages,
        ];
    }
}
