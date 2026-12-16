<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Themes, page layouts, front end modules and image sizes: administrator (CRUD,
 * modules per section, breakpoints, usage check), editor with only the "Front end
 * modules" permission and one module type, user without the themes module.
 */
final class ThemeSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
    ) {
    }

    public function getName(): string
    {
        return 'themes';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $name = 'MCP smoke theme '.$f->suffix;
        $root = null;

        try {
            $root = $f->page(0, 'root', 'Theme root', ['dns' => 'mcp-theme-'.$f->suffix.'.invalid', 'published' => 0]);

            $this->administrator($runner, $name, $root);
            $this->editor($runner, $root);
        } finally {
            if (null !== $root) {
                $f->trackSubtree($root);
            }

            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_theme WHERE name LIKE ?', [$name.'%']) as $theme) {
                $sizes = $this->connection->fetchFirstColumn('SELECT id FROM tl_image_size WHERE pid = ?', [(int) $theme]);

                foreach ($sizes as $size) {
                    $this->connection->executeStatement("DELETE FROM tl_version WHERE fromTable = 'tl_image_size_item' AND pid IN (SELECT id FROM tl_image_size_item WHERE pid = ?)", [(int) $size]);
                    $this->connection->delete('tl_image_size_item', ['pid' => (int) $size]);
                }

                foreach (['tl_layout', 'tl_module', 'tl_image_size'] as $table) {
                    $this->connection->executeStatement(\sprintf('DELETE FROM tl_version WHERE fromTable = ? AND pid IN (SELECT id FROM %s WHERE pid = ?)', $table), [$table, (int) $theme]);
                    $this->connection->delete($table, ['pid' => (int) $theme]);
                }

                $this->connection->delete('tl_version', ['fromTable' => 'tl_theme', 'pid' => (int) $theme]);
                $this->connection->delete('tl_theme', ['id' => (int) $theme]);
            }

            $f->cleanup();
        }
    }

    private function administrator(SmokeRunner $runner, string $name, int $root): void
    {
        $f = $this->fixtures;

        $created = $runner->call('theme_create', ['fields' => ['name' => $name, 'author' => 'MCP smoke']]);
        $theme = (int) ($created->data['id'] ?? 0);
        $runner->assert(!$created->isError && $theme > 0, 'theme_create creates a theme');

        if ($theme < 1) {
            return;
        }

        $runner->assert('validation_failed' === $this->error($runner->call('theme_create', ['fields' => ['name' => $name, 'author' => 'x']])), 'theme_create with a duplicate name returns validation_failed');

        $nav = $runner->call('module_create', ['theme_id' => $theme, 'fields' => ['name' => 'Main navigation', 'type' => 'navigation', 'levelOffset' => 0, 'showLevel' => 2]]);
        $html = $runner->call('module_create', ['theme_id' => $theme, 'fields' => ['name' => 'Footer HTML', 'type' => 'html', 'html' => '<p>Footer</p>']]);

        $navId = (int) ($nav->data['id'] ?? 0);
        $htmlId = (int) ($html->data['id'] ?? 0);
        $runner->assert(!$nav->isError && !$html->isError && $navId > 0 && $htmlId > 0, 'module_create creates a navigation and an HTML module');

        $modules = $runner->call('module_list', ['theme_id' => $theme, 'filters' => ['type' => 'html']]);
        $runner->assert(!$modules->isError && [$htmlId] === $runner->idsOf($modules->data), 'module_list filters by type');

        $layout = $runner->call('layout_create', [
            'theme_id' => $theme,
            'fields' => [
                'name' => 'Standard',
                'rows' => '3rw',
                'cols' => '1cl',
                'modules' => [['mod' => $navId, 'col' => 'header', 'enable' => true], ['mod' => 0, 'col' => 'main', 'enable' => true], ['mod' => $htmlId, 'col' => 'footer', 'enable' => true]],
            ],
        ]);

        $layoutId = (int) ($layout->data['id'] ?? 0);
        $stored = StringUtil::deserialize($this->connection->fetchOne('SELECT modules FROM tl_layout WHERE id = ?', [$layoutId]), true);
        $runner->assert(!$layout->isError && [$navId, 0, $htmlId] === array_map(static fn (array $m): int => (int) $m['mod'], $stored) && 'footer' === ($stored[2]['col'] ?? null), 'layout_create stores the modules per section');

        $get = $runner->call('layout_get', ['id' => $layoutId]);
        $runner->assert(!$get->isError && 'header' === ($get->data['modules'][0]['col'] ?? null), 'layout_get returns the modules as a list');

        $update = $runner->call('layout_update', ['id' => $layoutId, 'fields' => ['modules' => [['mod' => 0, 'col' => 'main', 'enable' => true], ['mod' => $htmlId, 'col' => 'footer', 'enable' => true]]]]);
        $stored = StringUtil::deserialize($this->connection->fetchOne('SELECT modules FROM tl_layout WHERE id = ?', [$layoutId]), true);
        $runner->assert(!$update->isError && 2 === \count($stored), 'layout_update replaces the modules');

        $size = $runner->call('image_size_create', ['theme_id' => $theme, 'fields' => ['name' => 'Teaser', 'width' => 800, 'height' => 450, 'resizeMode' => 'crop', 'densities' => '1x, 2x']]);
        $sizeId = (int) ($size->data['id'] ?? 0);
        $runner->assert(!$size->isError && $sizeId > 0, 'image_size_create creates an image size');

        $small = $runner->call('image_size_item_create', ['image_size_id' => $sizeId, 'fields' => ['media' => '(max-width: 600px)', 'width' => 600, 'height' => 600]]);
        $medium = $runner->call('image_size_item_create', ['image_size_id' => $sizeId, 'position' => 'first', 'fields' => ['media' => '(max-width: 1000px)', 'width' => 1000]]);

        $items = $runner->call('image_size_item_list', ['image_size_id' => $sizeId]);
        $runner->assert(!$items->isError && [(int) ($medium->data['id'] ?? 0), (int) ($small->data['id'] ?? 0)] === $runner->idsOf($items->data), 'image_size_item_create adds breakpoints in the requested order');

        $sizes = $runner->call('image_size_list', ['theme_id' => $theme]);
        $runner->assert(2 === ($sizes->data['items'][0]['breakpoint_count'] ?? null), 'image_size_list counts the breakpoints');

        $themes = $runner->call('theme_list', ['q' => $name]);
        $item = $themes->data['items'][0] ?? [];

        $runner->assert(1 === ($item['layout_count'] ?? null) && 2 === ($item['module_count'] ?? null) && 1 === ($item['image_size_count'] ?? null), 'theme_list counts layouts, modules and image sizes');

        $runner->assert(!$runner->call('image_size_item_update', ['id' => (int) ($small->data['id'] ?? 0), 'fields' => ['invisible' => true]])->isError, 'image_size_item_update changes a breakpoint');

        // Usages: a page with the layout, a content element with the image size and the module
        $page = $f->page($root, 'regular', 'Theme page', ['includeLayout' => 1, 'layout' => $layoutId]);
        $article = $f->insert('tl_article', ['pid' => $page, 'tstamp' => time(), 'title' => 'Theme article', 'inColumn' => 'main']);

        $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'image', 'size' => serialize(['', '', (string) $sizeId])]);
        $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'module', 'module' => $navId]);

        $runner->assert('blocked_by_usage' === $this->error($runner->call('layout_delete', ['id' => $layoutId])), 'layout_delete is refused while a page uses the layout');
        $runner->assert('blocked_by_usage' === $this->error($runner->call('image_size_delete', ['id' => $sizeId])), 'image_size_delete is refused while a content element uses the size');
        $runner->assert('blocked_by_usage' === $this->error($runner->call('module_delete', ['id' => $navId])), 'module_delete is refused while a content element shows the module');
        $runner->assert('blocked_by_usage' === $this->error($runner->call('theme_delete', ['id' => $theme])), 'theme_delete is refused while its layout, modules or sizes are used');

        // The HTML module is only used in the layout, which is deleted together with the theme
        $runner->assert('blocked_by_usage' === $this->error($runner->call('module_delete', ['id' => $htmlId, 'dry_run' => true])), 'module_delete is refused while a layout places the module');

        $dry = $runner->call('theme_delete', ['id' => $theme, 'dry_run' => true, 'ignore_references' => true]);
        $runner->assert(!$dry->isError && 7 === ($dry->data['deleted_count'] ?? null), 'theme_delete dry run includes layouts, modules, image sizes and breakpoints');

        $item = $runner->call('image_size_item_delete', ['id' => (int) ($small->data['id'] ?? 0)]);
        $runner->assert(!$item->isError && 1 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_image_size_item WHERE pid = ?', [$sizeId]), 'image_size_item_delete deletes a breakpoint');
    }

    private function editor(SmokeRunner $runner, int $root): void
    {
        $f = $this->fixtures;

        $theme = (int) $this->connection->fetchOne('SELECT id FROM tl_theme WHERE name LIKE ? ORDER BY id LIMIT 1', ['MCP smoke theme '.$f->suffix]);
        $layout = (int) $this->connection->fetchOne('SELECT id FROM tl_layout WHERE pid = ? LIMIT 1', [$theme]);

        $editor = $f->editor(
            'themes',
            $root,
            ['themes'],
            allowedFields: ['tl_module::name', 'tl_module::type', 'tl_module::html', 'tl_module::headline'],
            cud: ['tl_module::create', 'tl_module::update', 'tl_module::delete'],
            groupFields: ['themes' => serialize(['modules']), 'frontendModules' => serialize(['html'])],
        );

        $without = $f->editor('nothemes', $root, ['page'], groupFields: ['themes' => serialize(['modules', 'layout'])]);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $theme, $layout): void {
                $modules = $editorRunner->call('module_list', ['theme_id' => $theme]);
                $runner->assert(!$modules->isError && 2 === \count($modules->data['items'] ?? []), 'module_list (editor) works with the "Front end modules" permission');

                $html = $editorRunner->call('module_create', ['theme_id' => $theme, 'fields' => ['name' => 'Editor HTML', 'type' => 'html', 'html' => '<p>x</p>']]);

                $runner->assert(!$html->isError, 'module_create (editor) works with an allowed module type');
                $runner->assert(\in_array($this->error($editorRunner->call('module_create', ['theme_id' => $theme, 'fields' => ['name' => 'x', 'type' => 'search']])), ['permission_denied', 'validation_failed'], true), 'module_create (editor) with a module type without permission is rejected');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('layout_list', ['theme_id' => $theme])), 'layout_list (editor) without the "Page layouts" permission is denied');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('layout_get', ['id' => $layout])), 'layout_get (editor) without the "Page layouts" permission is denied');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('image_size_list')), 'image_size_list (editor) without the "Image sizes" permission is denied');
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('theme_list')), 'theme_list without the themes module is denied');
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('module_list')), 'module_list without the themes module is denied');
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
