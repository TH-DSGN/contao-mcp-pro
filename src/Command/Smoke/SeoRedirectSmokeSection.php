<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\BackendUser;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Redirect\RedirectStore;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * SEO audit and bulk update, redirects as URL rewrites or redirect pages:
 * administrator, editor with one website, user without the page module.
 */
final class SeoRedirectSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly RedirectStore $redirects,
    ) {
    }

    public function getName(): string
    {
        return 'SEO and redirects';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $kind = $this->redirects->defaultKind();

        try {
            $root = $f->page(0, 'root', 'SEO root', ['dns' => 'mcp-seo-'.$f->suffix.'.invalid', 'enableCanonical' => 1]);

            $pages = [
                $f->page($root, 'regular', 'SEO one', ['pageTitle' => 'Same title '.$f->suffix, 'description' => 'A description of the first page that is long enough for search.']),
                $f->page($root, 'regular', 'SEO two', ['pageTitle' => 'Same title '.$f->suffix]),
                $f->page($root, 'regular', 'SEO hidden', ['robots' => 'noindex,follow']),
            ];

            $foreignRoot = $f->page(0, 'root', 'SEO foreign', ['dns' => 'mcp-seo-foreign-'.$f->suffix.'.invalid']);
            $foreign = $f->page($foreignRoot, 'regular', 'SEO foreign page');

            // Before the first tool call: Contao keeps loaded page models, including
            // their permissions
            $editor = $f->editor('seo', $root, ['page'], allowedFields: ['tl_page::description', 'tl_page::pageTitle'], cud: ['tl_page::update']);
            $without = $f->editor('noseo', $root, ['news'], ownsPage: false);

            $this->seo($runner, $root, $pages);
            $this->redirects($runner, $kind, $root, $pages[0]);
            $this->editor($runner, $editor, $without, $kind, $root, $pages, $foreign);
        } finally {
            if (RedirectStore::REWRITE === $kind) {
                foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_url_rewrite WHERE name LIKE ?', ['MCP smoke%'.$f->suffix]) as $id) {
                    $this->connection->delete('tl_version', ['fromTable' => 'tl_url_rewrite', 'pid' => (int) $id]);
                    $this->connection->delete('tl_url_rewrite', ['id' => (int) $id]);
                }
            }

            foreach ($this->connection->fetchFirstColumn("SELECT id FROM tl_page WHERE type = 'redirect' AND title LIKE ?", ['MCP smoke%'.$f->suffix]) as $id) {
                $this->connection->delete('tl_version', ['fromTable' => 'tl_page', 'pid' => (int) $id]);
                $this->connection->delete('tl_page', ['id' => (int) $id]);
            }

            $f->cleanup();
        }
    }

    /**
     * @param list<int> $pages
     */
    private function seo(SmokeRunner $runner, int $root, array $pages): void
    {
        $audit = $runner->call('seo_audit', ['root_id' => $root]);
        $codes = [];

        foreach ($audit->data['items'] ?? [] as $item) {
            $codes[$item['id']] = array_column($item['issues'], 'code');
        }

        $runner->assert(!$audit->isError && 3 === ($audit->data['pages_checked'] ?? null), 'seo_audit checks the published pages of one website');
        $runner->assert(['duplicate_title'] === ($codes[$pages[0]] ?? null) && ['missing_description', 'duplicate_title'] === ($codes[$pages[1]] ?? null) && ['noindex'] === ($codes[$pages[2]] ?? null), 'seo_audit finds duplicate titles, missing descriptions and noindex pages');

        $dry = $runner->call('seo_update_bulk', ['dry_run' => true, 'pages' => [['id' => $pages[1], 'pageTitle' => 'Second title', 'description' => 'A description of the second page that is long enough for search.']]]);
        $runner->assert(!$dry->isError && 1 === ($dry->data['updated_count'] ?? null) && 'Same title '.$this->fixtures->suffix === $this->connection->fetchOne('SELECT pageTitle FROM tl_page WHERE id = ?', [$pages[1]]), 'seo_update_bulk dry run changes nothing');

        $failed = $runner->call('seo_update_bulk', ['pages' => [['id' => $pages[1], 'description' => 'Changed in a failing batch.'], ['id' => $pages[2], 'robots' => 'invalid']]]);

        $runner->assert($failed->isError && '' === (string) $this->connection->fetchOne('SELECT description FROM tl_page WHERE id = ?', [$pages[1]]), 'seo_update_bulk saves nothing if one page fails');

        $runner->call('seo_update_bulk', ['pages' => [['id' => $pages[1], 'pageTitle' => 'Second title', 'description' => 'A description of the second page that is long enough for search.']]]);

        $after = $runner->call('seo_audit', ['root_id' => $root, 'issues' => ['duplicate_title', 'missing_description']]);
        $runner->assert(!$after->isError && [] === ($after->data['items'] ?? null), 'seo_update_bulk fixes the findings of seo_audit');
    }

    private function redirects(SmokeRunner $runner, string $kind, int $root, int $page): void
    {
        $suffix = $this->fixtures->suffix;
        $place = RedirectStore::PAGE === $kind ? ['parent_id' => $root] : [];

        $first = $runner->call('redirect_create', ['source' => '/mcp-smoke-old-'.$suffix, 'target_page_id' => $page, 'name' => 'MCP smoke first '.$suffix, ...$place]);
        $second = $runner->call('redirect_create', ['source' => '/mcp-smoke-older-'.$suffix, 'target' => '/mcp-smoke-old-'.$suffix, 'name' => 'MCP smoke second '.$suffix, ...$place]);

        $firstId = (string) ($first->data['id'] ?? '');
        $secondId = (string) ($second->data['id'] ?? '');

        $runner->assert(!$first->isError && !$second->isError && str_starts_with($firstId, $kind.':'), 'redirect_create stores a '.('page' === $kind ? 'redirect page' : 'URL rewrite'));
        $runner->assert('/mcp-smoke-old-'.$suffix === ($first->data['redirect']['source'] ?? null), 'redirect_create reaches the requested source path');

        $list = $runner->call('redirect_list', ['q' => 'mcp-smoke-old']);
        $runner->assert(!$list->isError && \in_array($firstId, array_column($list->data['items'] ?? [], 'id'), true), 'redirect_list finds the redirect');

        $check = $runner->call('redirect_check');
        $chains = array_filter($check->data['issues'] ?? [], static fn (array $issue): bool => 'chain' === $issue['type'] && [$secondId, $firstId] === $issue['ids']);
        $runner->assert(!$check->isError && 1 === \count($chains), 'redirect_check finds a chain of two redirects');

        $update = $runner->call('redirect_update', ['id' => $secondId, 'target_page_id' => $page, 'status_code' => 'page' === $kind ? 303 : 302]);
        $check = $runner->call('redirect_check');
        $remaining = array_filter($check->data['issues'] ?? [], static fn (array $issue): bool => \in_array($secondId, $issue['ids'], true));
        $runner->assert(!$update->isError && [] === $remaining && ('page' === $kind ? 303 : 302) === ($update->data['redirect']['status_code'] ?? null), 'redirect_update resolves the chain');

        if (RedirectStore::PAGE === $kind) {
            $runner->assert('validation_failed' === $this->error($runner->call('redirect_update', ['id' => $firstId, 'status_code' => 307, 'dry_run' => true])), 'redirect_update rejects status codes redirect pages do not support');
        }

        $runner->assert('validation_failed' === $this->error($runner->call('redirect_update', ['id' => 'nonsense', 'active' => false])), 'redirect_update rejects invalid IDs');

        $delete = $runner->call('redirect_delete', ['id' => $secondId, 'dry_run' => true]);
        $runner->assert(!$delete->isError && 1 === ($delete->data['deleted_count'] ?? null), 'redirect_delete dry run');
    }

    /**
     * @param list<int> $pages
     */
    private function editor(SmokeRunner $runner, BackendUser $editor, BackendUser $without, string $kind, int $root, array $pages, int $foreign): void
    {
        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $kind, $root, $pages, $foreign): void {
                $audit = $editorRunner->call('seo_audit');
                $ids = array_column($audit->data['items'] ?? [], 'id');

                $runner->assert(!$audit->isError && \in_array($pages[2], $ids, true) && !\in_array($foreign, $ids, true), 'seo_audit (editor) covers only mounted pages');
                $runner->assert('not_found' === $this->error($editorRunner->call('seo_update_bulk', ['dry_run' => true, 'pages' => [['id' => $foreign, 'description' => 'x']]])), 'seo_update_bulk (editor) of a foreign page returns not_found');
                $runner->assert('field_not_allowed' === $this->error($editorRunner->call('seo_update_bulk', ['dry_run' => true, 'pages' => [['id' => $pages[0], 'canonicalLink' => 'https://example.com/']]])), 'seo_update_bulk (editor) of a field without permission returns field_not_allowed');

                $create = $editorRunner->call('redirect_create', ['source' => '/mcp-editor', 'target' => '/x', 'parent_id' => $root, 'dry_run' => true]);
                $runner->assert('permission_denied' === $this->error($create), RedirectStore::REWRITE === $kind ? 'redirect_create (editor) without the URL rewrites module is denied' : 'redirect_create (editor) without the redirect page type is denied');
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('seo_audit')), 'seo_audit without the page module is denied');
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('redirect_list')), 'redirect_list without the page or URL rewrites module is denied');
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
