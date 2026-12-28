<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Columns\ColumnWrappers;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

final class ColumnsSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'columns';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(ColumnWrappers::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('columns_create', ['parent_id' => 1, 'columns' => [['elements' => []]]])), 'columns_create without the extension returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');

        $page = $f->page(0, 'root', 'Columns root', ['dns' => 'mcp-columns-'.$f->suffix.'.invalid', 'published' => 0]);
        $article = $f->insert('tl_article', ['pid' => $page, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Columns']);

        $text = static fn (string $value): array => ['fields' => ['type' => 'text', 'text' => $value]];
        $columns = [['elements' => [$text('a'), $text('b')]], ['elements' => [$text('c')]]];
        $set = ['rs_columns_start', 'rs_column_start', 'text', 'text', 'rs_column_stop', 'rs_column_start', 'text', 'rs_column_stop', 'rs_columns_stop'];

        try {
            $dry = $runner->call('columns_create', ['parent_id' => $article, 'columns' => $columns, 'dry_run' => true]);
            $runner->assert(!$dry->isError && 9 === ($dry->data['created'] ?? null) && [] === $this->types($article), 'columns_create dry run stores nothing');

            $created = $runner->call('columns_create', ['parent_id' => $article, 'columns' => $columns, 'large' => '1-2']);

            $runner->assert(!$created->isError && 9 === ($created->data['created'] ?? null) && $set === $this->types($article), 'columns_create creates balanced columns without duplicate stop elements');

            $runner->assert(!$runner->call('columns_create', ['parent_id' => $article, 'columns' => $columns, 'position' => 'first'])->isError && [...$set, ...$set] === $this->types($article), 'columns_create works in front of other columns');
            $runner->assert('validation_failed' === $this->error($runner->call('columns_create', ['parent_id' => $article, 'columns' => [['elements' => [['fields' => ['type' => 'rs_column_stop']]]]]])) && 18 === \count($this->types($article)), 'columns_create refuses elements that break the columns');

            $runner->assert('validation_failed' === $this->error($runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'rs_columns_stop']])), 'content_create refuses a stop element without a start element');

            $start = $runner->call('content_create', ['parent_id' => $article, 'position' => 'first', 'fields' => ['type' => 'rs_columns_start', 'rs_columns_large' => '2']]);
            $stop = (int) ($start->data['stop_element_id'] ?? 0);
            $runner->assert(!$start->isError && $stop > 0 && ['rs_columns_start', 'rs_columns_stop', ...$set, ...$set] === $this->types($article), 'content_create adds the stop element to a start element');

            $deleted = $runner->call('content_delete', ['id' => $stop, 'dry_run' => true]);
            $runner->assert(!$deleted->isError && '' !== (string) ($deleted->data['warning'] ?? ''), 'content_delete warns about incomplete columns');

            $changed = $runner->call('content_update', ['id' => $stop, 'fields' => ['type' => 'text', 'text' => 'x'], 'dry_run' => true]);
            $runner->assert(!$changed->isError && '' !== (string) ($changed->data['warning'] ?? ''), 'content_update warns if a new type breaks columns');

            $moved = $runner->call('content_move', ['id' => $stop, 'position' => 'first', 'dry_run' => true]);
            $runner->assert(!$moved->isError && '' !== (string) ($moved->data['warning'] ?? ''), 'content_move warns about incomplete columns');

            $this->editors($runner, $page, $article, $columns);
        } finally {
            $f->trackSubtree($page);
            $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_content'", [$undo]);

            $f->cleanup();
        }
    }

    /**
     * @param list<array<string, mixed>> $columns
     */
    private function editors(SmokeRunner $runner, int $page, int $article, array $columns): void
    {
        $f = $this->fixtures;
        $arguments = ['parent_id' => $article, 'columns' => $columns, 'dry_run' => true];
        $wrappers = ['rs_columns_start', 'rs_columns_stop', 'rs_column_start', 'rs_column_stop'];
        $fields = ['tl_content::type', 'tl_content::text', 'tl_content::rs_columns_large', 'tl_content::rs_columns_small'];

        // Each new editor takes over the page, so they are created one after the other
        foreach ([
            ['columns', ['article'], ['text', ...$wrappers], null, 'works with the element permissions'],
            ['nocolumns', ['article'], ['text'], 'permission_denied', 'without the column elements is denied'],
            ['noarticles', ['page'], ['text', ...$wrappers], 'permission_denied', 'without the article module is denied'],
        ] as [$name, $modules, $elements, $expected, $label]) {
            $user = $f->editor($name, $page, $modules, allowedFields: $fields, elements: $elements, cud: ['tl_content::create', 'tl_content::update']);

            $this->securityContext->runAs(
                $user,
                function () use ($runner, $user, $arguments, $expected, $label): void {
                    $as = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'));
                    $runner->assert($expected === $this->error($as->call('columns_create', $arguments)), 'columns_create (editor) '.$label);
                },
            );
        }
    }

    /**
     * @return list<string>
     */
    private function types(int $article): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn("SELECT type FROM tl_content WHERE ptable = 'tl_article' AND pid = ? ORDER BY sorting, id", [$article]));
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
