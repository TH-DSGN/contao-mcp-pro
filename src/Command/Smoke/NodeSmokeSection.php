<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Node\NodeEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

final class NodeSmokeSection implements SmokeSectionInterface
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
        return 'nodes';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(NodeEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('node_list')), 'node_list without the extension returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $name = 'MCP smoke '.$f->suffix;

        try {
            $dry = $runner->call('node_create', ['fields' => ['name' => $name], 'dry_run' => true]);
            $runner->assert(!$dry->isError && [] === $this->ids($name), 'node_create dry run stores nothing');

            $folder = $this->id($runner->call('node_create', ['fields' => ['name' => $name.' folder', 'type' => 'folder']]));
            $node = $this->id($runner->call('node_create', ['parent_id' => $folder, 'fields' => ['name' => $name.' node', 'alias' => 'mcp-smoke-'.$f->suffix]]));

            $runner->assert($folder > 0 && $node > 0 && 'content' === ($runner->call('node_get', ['id' => $node])->data['type'] ?? null), 'node_create creates a folder and a content node');
            $runner->assert('validation_failed' === $this->error($runner->call('node_create', ['parent_id' => $node, 'fields' => ['name' => $name]])), 'node_create refuses a parent that is not a folder');
            $runner->assert([$node] === $runner->idsOf($runner->call('node_list', ['filters' => ['parent_id' => $folder]])->data), 'node_list filters by folder');

            $text = $this->id($runner->call('content_create', ['parent_table' => 'tl_node', 'parent_id' => $node, 'fields' => ['type' => 'text', 'text' => '<p>Node</p>']]));

            $runner->assert($text > 0 && [$text] === $runner->idsOf($runner->call('content_list', ['ptable' => 'tl_node', 'pid' => $node])->data) && 1 === ($runner->call('node_get', ['id' => $node])->data['element_count'] ?? null), 'content_create adds an element to a node');
            $runner->assert('validation_failed' === $this->error($runner->call('content_create', ['parent_table' => 'tl_node', 'parent_id' => $folder, 'fields' => ['type' => 'text', 'text' => 'x']])), 'content_create refuses a folder node');
            $runner->assert(!$runner->call('node_update', ['id' => $node, 'fields' => ['name' => $name.' renamed']])->isError && $name.' renamed' === $this->connection->fetchOne('SELECT name FROM tl_node WHERE id = ?', [$node]), 'node_update changes a node');
            $runner->assert(!$runner->call('node_move', ['id' => $node, 'parent_id' => 0, 'position' => 'first'])->isError && 0 === (int) $this->connection->fetchOne('SELECT pid FROM tl_node WHERE id = ?', [$node]) && !$runner->call('node_move', ['id' => $node, 'parent_id' => $folder])->isError, 'node_move moves a node');

            $page = $f->page(0, 'root', 'Node root', ['dns' => 'mcp-nodes-'.$f->suffix.'.invalid', 'published' => 0]);
            $article = $f->insert('tl_article', ['pid' => $page, 'sorting' => 128, 'tstamp' => time(), 'title' => $name]);
            $element = $this->id($runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'nodes', 'nodes' => [$node]]]));
            $f->track('tl_content', $element);
            $runner->assert($element > 0 && 'blocked_by_usage' === $this->error($runner->call('node_delete', ['id' => $folder])), 'node_delete is blocked while an element shows a node of the folder');

            $this->connection->update('tl_content', ['type' => 'text', 'nodes' => null, 'text' => '{{insert_nodes::999999999,'.$node.'}}'], ['id' => $element]);
            $runner->assert('blocked_by_usage' === $this->error($runner->call('node_delete', ['id' => $node])), 'node_delete finds the node in the list of an insert tag');
            $this->connection->update('tl_content', ['text' => ''], ['id' => $element]);

            $this->editors($runner, $page, $folder, $node, $text);

            $runner->assert(!$runner->call('node_delete', ['id' => $folder])->isError && [] === $this->ids($name) && false === $this->connection->fetchOne('SELECT id FROM tl_content WHERE id = ?', [$text]), 'node_delete deletes a folder with its nodes and their content');
        } finally {
            foreach ($this->ids($name) as $id) {
                $this->connection->delete('tl_content', ['pid' => $id, 'ptable' => 'tl_node']);
                $this->connection->delete('tl_node', ['id' => $id]);
            }

            $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_node'", [$undo]);

            $f->cleanup();
        }
    }

    private function editors(SmokeRunner $runner, int $page, int $folder, int $node, int $text): void
    {
        $f = $this->fixtures;
        $cud = ['tl_node::create', 'tl_node::update', 'tl_node::delete', 'tl_content::create', 'tl_content::update', 'tl_content::delete'];
        $fields = ['tl_content::text', 'tl_node::name', 'tl_node::type'];

        $editor = $f->editor('nodes', $page, ['nodes'], allowedFields: $fields, elements: ['text'], cud: $cud, groupFields: ['nodeMounts' => serialize([$folder]), 'nodePermissions' => serialize(['create', 'edit', 'content'])]);
        $foreign = $f->editor('nonodes', $page, ['nodes'], allowedFields: $fields, elements: ['text'], cud: $cud);
        $without = $f->editor('nonodemodule', $page, ['page', 'article'], elements: ['text'], cud: $cud);

        $run = fn (mixed $user, \Closure $checks): mixed => $this->securityContext->runAs($user, static fn (): mixed => $checks(new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'))));

        $run(
            $editor,
            function (SmokeRunner $as) use ($runner, $node, $folder, $text): void {
                $runner->assert($node > 0 && \in_array($node, $runner->idsOf($as->call('node_list')->data), true), 'node_list (editor) shows the mounted nodes');
                $runner->assert(!$as->call('content_update', ['id' => $text, 'fields' => ['text' => '<p>Editor</p>']])->isError, 'content_update (editor) changes the content of a mounted node');
                $runner->assert(!$as->call('node_create', ['parent_id' => $folder, 'fields' => ['name' => 'x'], 'dry_run' => true])->isError, 'node_create (editor) works in a mounted folder');
                $runner->assert('permission_denied' === $this->error($as->call('node_create', ['fields' => ['name' => 'x'], 'dry_run' => true])), 'node_create (editor) at the top level needs its own permission');
                $runner->assert('permission_denied' === $this->error($as->call('node_delete', ['id' => $node, 'dry_run' => true])), 'node_delete (editor) needs the delete permission');
            },
        );

        $run(
            $foreign,
            function (SmokeRunner $as) use ($runner, $node, $text): void {
                $runner->assert('not_found' === $this->error($as->call('node_get', ['id' => $node])) && 'not_found' === $this->error($as->call('content_get', ['id' => $text])), 'nodes that are not mounted and their content are not visible');
            },
        );

        $run(
            $without,
            function (SmokeRunner $as) use ($runner, $text): void {
                $runner->assert('permission_denied' === $this->error($as->call('node_list')) && 'permission_denied' === $this->error($as->call('content_get', ['id' => $text])), 'nodes without the nodes module are denied');
            },
        );
    }

    private function id(ToolOutcome $outcome): int
    {
        return $outcome->isError ? 0 : (int) ($outcome->data['id'] ?? 0);
    }

    /**
     * @return list<int>
     */
    private function ids(string $name): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_node WHERE name LIKE ?', [$name.'%']));
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
