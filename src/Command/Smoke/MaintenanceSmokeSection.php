<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Versions, cache, insert tags, health check and installed bundles.
 */
final class MaintenanceSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly Connection $connection,
        private readonly McpSecurityContext $securityContext,
    ) {
    }

    public function getName(): string
    {
        return 'maintenance';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $root = null;

        try {
            $root = $f->page(0, 'root', 'MCP maintenance '.$f->suffix, ['dns' => 'maintenance-'.$f->suffix.'.example', 'fallback' => '1', 'language' => 'en']);
            $page = $f->page($root, 'regular', 'MCP maintenance page '.$f->suffix);
            $article = $f->insert('tl_article', ['pid' => $page, 'tstamp' => time(), 'title' => 'MCP maintenance article', 'inColumn' => 'main', 'published' => '1']);

            $this->versions($runner, $article);
            $this->system($runner);
            $this->permissions($runner, $article);
        } finally {
            if (null !== $root) {
                $f->trackSubtree($root);
            }

            $f->cleanup();
        }
    }

    private function versions(SmokeRunner $runner, int $article): void
    {
        $created = $runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'text', 'text' => '<p>First</p>']]);
        $id = (int) ($created->data['id'] ?? 0);
        $runner->assert(!$created->isError && $id > 0, 'content_create creates a text element for the version test');

        if ($id < 1) {
            return;
        }

        $this->fixtures->track('tl_content', $id);
        $runner->call('content_update', ['id' => $id, 'fields' => ['text' => '<p>Second</p>']]);

        $list = $runner->call('version_list', ['table' => 'tl_content', 'id' => $id]);
        $items = $list->data['items'] ?? [];
        $runner->assert(!$list->isError && \count($items) >= 2 && true === ($items[0]['active'] ?? null) && \in_array('text', $items[0]['changed_fields'] ?? [], true), 'version_list lists the versions with the changed fields');

        $first = (int) ($items[\count($items) - 1]['version'] ?? 0);
        $shown = $runner->call('version_list', ['table' => 'tl_content', 'id' => $id, 'show' => $first]);
        $runner->assert(str_contains((string) ($shown->data['values']['text'] ?? ''), 'First') && \in_array('values', $shown->data['_untrusted_fields'] ?? [], true), 'version_list shows the stored values of a version');

        $dry = $runner->call('version_restore', ['table' => 'tl_content', 'id' => $id, 'version' => $first, 'dry_run' => true]);
        $runner->assert(!$dry->isError && isset($dry->data['changes']['text']) && str_contains($this->text($id), 'Second'), 'version_restore dry_run shows the changes and keeps the record');

        $restored = $runner->call('version_restore', ['table' => 'tl_content', 'id' => $id, 'version' => $first]);
        $runner->assert(!$restored->isError && str_contains($this->text($id), 'First'), 'version_restore restores the version');

        $active = (int) $this->connection->fetchOne('SELECT version FROM tl_version WHERE fromTable = ? AND pid = ? AND active = 1', ['tl_content', $id]);
        $runner->assert($first === $active, 'version_restore marks the restored version as active');

        $missing = $runner->call('version_restore', ['table' => 'tl_content', 'id' => $id, 'version' => 999]);
        $runner->assert('not_found' === $this->error($missing), 'version_restore of a missing version is not_found');

        $users = $runner->call('version_list', ['table' => 'tl_user', 'id' => (int) $runner->context->user->id]);
        $runner->assert('permission_denied' === $this->error($users), 'version_list of users (passwords) is denied');

        $unknown = $runner->call('version_list', ['table' => 'tl_nonexistent', 'id' => 1]);
        $runner->assert('not_found' === $this->error($unknown), 'version_list of an unknown table is not_found');
    }

    private function system(SmokeRunner $runner): void
    {
        $tags = $runner->call('insert_tags_list');
        $names = array_column($tags->data['items'] ?? [], 'name');
        $runner->assert(!$tags->isError && \in_array('link_url', $names, true) && \in_array('iflng', $names, true) && \in_array('urlencode', $tags->data['flags'] ?? [], true), 'insert_tags_list lists inline and block tags and flags');

        $filtered = $runner->call('insert_tags_list', ['q' => 'news']);
        $runner->assert([] === array_filter(array_column($filtered->data['items'] ?? [], 'name'), static fn (string $name): bool => !str_contains($name, 'news')), 'insert_tags_list filters by name');

        $dry = $runner->call('cache_clear', ['targets' => ['pages', 'scripts'], 'dry_run' => true]);
        $runner->assert(!$dry->isError && ['pages', 'scripts'] === ($dry->data['cleared'] ?? null), 'cache_clear dry_run names the caches');

        $cleared = $runner->call('cache_clear', ['targets' => ['scripts']]);
        $runner->assert(!$cleared->isError && false === ($cleared->data['dry_run'] ?? null), 'cache_clear clears the script cache');

        $health = $runner->call('health_check');
        $checks = array_column($health->data['checks'] ?? [], 'status', 'name');
        $runner->assert(!$health->isError && 'ok' === ($checks['database'] ?? null) && isset($checks['migrations'], $checks['mcp_endpoint']), 'health_check returns the checks');

        $bundles = $runner->call('installed_bundles', ['q' => 'contao']);
        $runner->assert(!$bundles->isError && \in_array('contao/core-bundle', array_column($bundles->data['packages'] ?? [], 'name'), true) && \in_array('ContaoCoreBundle', $bundles->data['bundles'] ?? [], true), 'installed_bundles lists the packages and bundles');
    }

    private function permissions(SmokeRunner $runner, int $article): void
    {
        $f = $this->fixtures;
        $other = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'text', 'text' => '<p>Other</p>']);
        $outside = $f->page(0, 'root', 'MCP maintenance outside '.$f->suffix, ['dns' => 'maintenance-outside-'.$f->suffix.'.example', 'fallback' => '1', 'language' => 'en']);
        $ownArticle = $f->insert('tl_article', ['pid' => $outside, 'tstamp' => time(), 'title' => 'MCP maintenance own', 'inColumn' => 'main', 'published' => '1']);
        $own = $f->insert('tl_content', ['pid' => $ownArticle, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'text', 'text' => '<p>Own</p>']);

        $f->trackSubtree($outside);

        $editor = $f->editor('maintenance', $outside, ['article']);
        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $other, $own): void {
                $runner->assert(!$editorRunner->call('version_list', ['table' => 'tl_content', 'id' => $own])->isError, 'version_list (record in the page mounts) works for editors');
                $runner->assert('not_found' === $this->error($editorRunner->call('version_list', ['table' => 'tl_content', 'id' => $other])), 'version_list (record outside the page mounts) is not_found');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('cache_clear', ['dry_run' => true])), 'cache_clear (without the module "Maintenance") is denied');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('health_check')), 'health_check (no administrator) is denied');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('installed_bundles')), 'installed_bundles (no administrator) is denied');
                $runner->assert(!$editorRunner->call('insert_tags_list')->isError, 'insert_tags_list works for editors');
            },
        );

        $maintainer = $f->editor('maintainer', $outside, ['maintenance']);
        $maintainerRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($maintainer, 'smoke_test'));

        $this->securityContext->runAs(
            $maintainer,
            static fn () => $runner->assert(!$maintainerRunner->call('cache_clear', ['dry_run' => true])->isError, 'cache_clear (module "Maintenance") is allowed'),
        );
    }

    private function text(int $id): string
    {
        return (string) $this->connection->fetchOne('SELECT text FROM tl_content WHERE id = ?', [$id]);
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
