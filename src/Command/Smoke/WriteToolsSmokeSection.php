<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\BackendUser;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * The write tools for pages, articles and content elements as administrator and
 * as an editor with a page mount.
 */
final class WriteToolsSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
    ) {
    }

    public function getName(): string
    {
        return 'write tools';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $root = 0;

        try {
            $theme = $f->insert('tl_theme', ['tstamp' => time(), 'name' => 'MCP write tools '.$f->suffix]);
            $layout = $f->insert('tl_layout', ['pid' => $theme, 'tstamp' => time(), 'name' => 'MCP write tools', 'rows' => '1rw', 'cols' => '1cl', 'modules' => serialize([['mod' => '0', 'col' => 'main', 'enable' => '1']])]);
            $root = $f->page(0, 'root', 'Write root', ['dns' => 'mcp-write-'.$f->suffix.'.invalid', 'language' => 'en', 'fallback' => 1, 'includeLayout' => 1, 'layout' => $layout, 'published' => 0]);
            $mount = $f->page($root, 'regular', 'Write mount');
            $mountArticle = $f->insert('tl_article', ['pid' => $mount, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Mount article', 'alias' => 'mcp-write-'.$f->suffix.'-a', 'inColumn' => 'main']);

            $editor = $f->editor(
                'writetools',
                $mount,
                ['page', 'article'],
                allowedFields: ['tl_page::title', 'tl_content::type', 'tl_content::headline', 'tl_content::text', 'tl_content::invisible'],
                elements: ['headline', 'text'],
                cud: ['tl_content::create', 'tl_content::update', 'tl_content::delete'],
            );

            $this->pages($runner, $root);
            $this->articlesAndContent($runner, $root);
            $this->editor($runner, new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test')), $editor, $root, $mount, $mountArticle);
        } finally {
            if ($root > 0) {
                $f->trackSubtree($root);
            }

            $f->cleanup();
        }
    }

    private function pages(SmokeRunner $runner, int $root): void
    {
        $f = $this->fixtures;
        $pagesBefore = $this->count('tl_page');

        $dry = $runner->call('page_create', ['parent_id' => $root, 'fields' => ['title' => 'Dry page'], 'dry_run' => true]);
        $runner->assert(!$dry->isError && true === $dry->data['dry_run'] && $pagesBefore === $this->count('tl_page'), 'page_create dry run saves nothing');

        $created = $runner->call('page_create', ['parent_id' => $root, 'fields' => ['title' => 'Services & Prices '.$f->suffix]]);
        $page = (int) ($created->data['id'] ?? 0);
        $runner->assert(!$created->isError && str_starts_with((string) $this->value('tl_page', $page, 'alias'), 'services-prices') && 1 === \count($created->data['articles'] ?? []), 'page_create generates the alias and reports the first article');

        $updated = $runner->call('page_update', ['id' => $page, 'fields' => ['pageTitle' => 'SEO title', 'published' => true]]);
        $runner->assert(!$updated->isError && ['pageTitle', 'published'] === array_keys($updated->data['changes'] ?? []), 'page_update changes the passed fields');

        $tree = $runner->call('pages_create_tree', [
            'parent_id' => $root,
            'position' => 'first',
            'pages' => [
                [
                    'fields' => ['title' => 'Shop '.$f->suffix],
                    'children' => [
                        ['fields' => ['title' => 'Products '.$f->suffix]],
                        ['fields' => ['title' => 'Cart '.$f->suffix, 'hide' => true]],
                    ],
                ],
            ],
        ]);

        $shop = (int) ($tree->data['pages'][0]['id'] ?? 0);
        $children = array_column($tree->data['pages'][0]['children'] ?? [], 'id');

        $runner->assert(!$tree->isError && 3 === ($tree->data['created'] ?? null) && $children === $this->childIds('tl_page', $shop), 'pages_create_tree creates the nested pages in order');
        $runner->assert($shop === ($this->childIds('tl_page', $root)[0] ?? null), 'pages_create_tree honours the position');

        $pagesBefore = $this->count('tl_page');

        $failed = $runner->call('pages_create_tree', [
            'parent_id' => $root,
            'pages' => [
                ['fields' => ['title' => 'Valid '.$f->suffix], 'children' => [['fields' => ['title' => '']]]],
            ],
        ]);

        $runner->assert('validation_failed' === $this->error($failed) && 'pages[0].children[0]' === ($failed->data['details']['path'] ?? null) && $pagesBefore === $this->count('tl_page'), 'pages_create_tree saves nothing if one page fails and names it');

        [$products, $cart] = $children + [0, 0];
        $moved = $runner->call('page_move', ['id' => $cart, 'position' => ['before' => $products]]);

        $runner->assert(!$moved->isError && [$cart, $products] === $this->childIds('tl_page', $shop), 'page_move reorders the siblings');
        $runner->assert('validation_failed' === $this->error($runner->call('page_move', ['id' => $shop, 'parent_id' => $products])), 'page_move into the own subtree is rejected');

        $deleted = $runner->call('page_delete', ['id' => $shop]);
        $runner->assert(!$deleted->isError && 3 === \count($deleted->data['deleted']['tl_page'] ?? []) && false === $this->value('tl_page', $shop, 'id'), 'page_delete removes the page with its subpages');
    }

    private function articlesAndContent(SmokeRunner $runner, int $root): void
    {
        $page = $this->fixtures->page($root, 'regular', 'Content page', ['sorting' => 1024]);

        $article = (int) ($runner->call('article_create', ['page_id' => $page, 'fields' => ['title' => 'Second']])->data['id'] ?? 0);
        $first = $runner->call('article_create', ['page_id' => $page, 'position' => 'first', 'fields' => ['title' => 'First', 'published' => true]]);

        $runner->assert(!$first->isError && [(int) ($first->data['id'] ?? 0), $article] === $this->childIds('tl_article', $page) && 'main' === $this->value('tl_article', $article, 'inColumn'), 'article_create places the article and defaults to the main column');
        $runner->assert('validation_failed' === $this->error($runner->call('article_create', ['page_id' => $page, 'fields' => ['title' => 'X', 'inColumn' => 'nowhere']])), 'article_create rejects an unknown column');

        $tree = $runner->call('content_create_tree', [
            'parent_id' => $article,
            'elements' => [
                ['fields' => ['type' => 'headline', 'headline' => ['value' => 'Offer', 'unit' => 'h2']]],
                [
                    'fields' => ['type' => 'element_group'],
                    'children' => [
                        ['fields' => ['type' => 'text', 'text' => '<p>Web design from 990 EUR</p>']],
                    ],
                ],
            ],
        ]);

        $headline = (int) ($tree->data['elements'][0]['id'] ?? 0);
        $group = (int) ($tree->data['elements'][1]['id'] ?? 0);
        $text = (int) ($tree->data['elements'][1]['children'][0]['id'] ?? 0);
        $runner->assert(!$tree->isError && 'tl_content' === $this->value('tl_content', $text, 'ptable') && $group === (int) $this->value('tl_content', $text, 'pid'), 'content_create_tree creates nested elements');

        $countBefore = $this->count('tl_content');
        $failed = $runner->call('content_create_tree', ['parent_id' => $article, 'elements' => [['fields' => ['type' => 'text', 'text' => '<p>ok</p>']], ['fields' => ['type' => 'no_such_type']]]]);
        $runner->assert($failed->isError && 'elements[1]' === ($failed->data['details']['path'] ?? null) && $countBefore === $this->count('tl_content'), 'content_create_tree saves nothing if one element fails');

        $patched = $runner->call('content_patch', ['id' => $text, 'search' => '990 EUR', 'replace' => '1.190 EUR']);

        $runner->assert(!$patched->isError && '<p>Web design from 1.190 EUR</p>' === $this->value('tl_content', $text, 'text'), 'content_patch replaces the passage');
        $runner->assert('conflict' === $this->error($runner->call('content_patch', ['id' => $text, 'search' => 'missing', 'replace' => 'x'])), 'content_patch without a match changes nothing');

        $created = $runner->call('content_create', ['parent_id' => $article, 'position' => ['after' => $headline], 'fields' => ['type' => 'text', 'text' => '<p>Intro</p>', 'invisible' => true]]);
        $intro = (int) ($created->data['id'] ?? 0);

        $runner->assert(!$created->isError && [$headline, $intro, $group] === $this->childIds('tl_content', $article) && '1' === (string) $this->value('tl_content', $intro, 'invisible'), 'content_create inserts the element at the position');
        $runner->assert('validation_failed' === $this->error($runner->call('content_create', ['parent_id' => $article, 'fields' => ['text' => 'no type']])), 'content_create without a type is rejected');

        $moved = $runner->call('content_move', ['id' => $group, 'position' => 'first']);

        $runner->assert(!$moved->isError && [$group, $headline, $intro] === $this->childIds('tl_content', $article), 'content_move reorders the elements');
        $runner->assert('validation_failed' === $this->error($runner->call('content_move', ['id' => $group, 'parent_id' => $text, 'parent_table' => 'tl_content'])), 'content_move into a nested child is rejected');

        $updated = $runner->call('content_update', ['id' => $headline, 'fields' => ['headline' => 'Our offer']]);
        $runner->assert(!$updated->isError && str_contains((string) $this->value('tl_content', $headline, 'headline'), 'Our offer'), 'content_update keeps the unit when only the text is passed');

        $deleted = $runner->call('content_delete', ['id' => $group]);
        $runner->assert(!$deleted->isError && [$group, $text] === ($deleted->data['deleted']['tl_content'] ?? null) && null !== ($deleted->data['undo_id'] ?? null), 'content_delete removes nested elements into the undo list');

        // Elements in an accordion get the section headline (onpalette callback of the core)
        $accordionTree = [
            'parent_id' => $article,
            'elements' => [[
                'fields' => ['type' => 'accordion'],
                'children' => [['fields' => ['type' => 'text', 'sectionHeadline' => ['value' => 'What does it cost?', 'unit' => 'h3'], 'text' => '<p>990 EUR</p>']]],
            ]],
        ];

        $countBefore = $this->count('tl_content');
        $accordionDry = $runner->call('content_create_tree', [...$accordionTree, 'dry_run' => true]);

        $runner->assert(!$accordionDry->isError && $countBefore === $this->count('tl_content'), 'content_create_tree (dry_run) accepts the section headline of a new accordion');

        $accordion = $runner->call('content_create_tree', $accordionTree);

        $section = (int) ($accordion->data['elements'][0]['children'][0]['id'] ?? 0);
        $sectionGet = $runner->call('content_get', ['id' => $section]);

        $runner->assert(!$accordion->isError && 'What does it cost?' === ($sectionGet->data['sectionHeadline']['value'] ?? null), 'content_create_tree sets the section headline of elements in an accordion');

        $sectionUpdated = $runner->call('content_update', ['id' => $section, 'fields' => ['sectionHeadline' => ['value' => 'Prices', 'unit' => 'h3']]]);

        $runner->assert(!$sectionUpdated->isError && str_contains((string) $this->value('tl_content', $section, 'sectionHeadline'), 'Prices'), 'content_update changes the section headline');
        $runner->assert('field_not_allowed' === $this->error($runner->call('content_update', ['id' => $headline, 'fields' => ['sectionHeadline' => ['value' => 'x', 'unit' => 'h3']]])), 'content_update outside an accordion rejects the section headline');

        // Contao 5.7+: the rows of a description list are widgets of their own
        if (isset($GLOBALS['BE_FFL']['rowWizard'], $GLOBALS['TL_DCA']['tl_content']['palettes']['description_list'])) {
            $rows = [['key' => 'Size & weight', 'value' => '10 cm < 1 m'], ['key' => 'Color', 'value' => 'red {{br}}']];
            $list = $runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'description_list', 'data' => $rows]]);
            $listId = (int) ($list->data['id'] ?? 0);

            $runner->assert(!$list->isError && $rows === ($runner->call('content_get', ['id' => $listId])->data['data'] ?? null), 'content_create stores the rows of a description list');

            $rows[0]['value'] = '12 cm';
            $listUpdated = $runner->call('content_update', ['id' => $listId, 'fields' => ['data' => $rows]]);

            $runner->assert(!$listUpdated->isError && $rows === ($runner->call('content_get', ['id' => $listId])->data['data'] ?? null), 'content_update changes a row and keeps the others');
            $runner->assert('validation_failed' === $this->error($runner->call('content_update', ['id' => $listId, 'fields' => ['data' => [['name' => 'x']]]])), 'content_update with an unknown row field is rejected');
            $runner->assert($rows === ($runner->call('content_get', ['id' => $listId])->data['data'] ?? null), 'a rejected row change keeps the stored rows');
        }

        $articleDeleted = $runner->call('article_delete', ['id' => $article]);
        $runner->assert(!$articleDeleted->isError && false === $this->value('tl_content', $headline, 'id'), 'article_delete removes the article with its elements');
    }

    private function editor(SmokeRunner $runner, SmokeRunner $editorRunner, BackendUser $editor, int $root, int $mount, int $mountArticle): void
    {
        $foreign = $this->fixtures->page($root, 'regular', 'Foreign', ['sorting' => 2048]);
        $foreignArticle = $this->fixtures->insert('tl_article', ['pid' => $foreign, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Foreign article', 'alias' => 'mcp-write-'.$this->fixtures->suffix.'-f', 'inColumn' => 'main']);

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $mount, $mountArticle, $foreignArticle, $foreign): void {
                $created = $editorRunner->call('content_create', ['parent_id' => $mountArticle, 'fields' => ['type' => 'text', 'text' => '<p>By the editor</p>']]);
                $runner->assert(!$created->isError, 'content_create (editor) works in the page mount');

                $patched = $editorRunner->call('content_patch', ['id' => (int) ($created->data['id'] ?? 0), 'search' => 'editor', 'replace' => 'editorial team']);

                $runner->assert(!$patched->isError, 'content_patch (editor) works in the page mount');

                $runner->assert('permission_denied' === $this->error($editorRunner->call('content_create', ['parent_id' => $mountArticle, 'fields' => ['type' => 'html', 'html' => '<b>x</b>']])), 'content_create (editor) with a forbidden element type is denied');

                $foreignContent = $this->fixtures->insert('tl_content', ['pid' => $foreignArticle, 'ptable' => 'tl_article', 'sorting' => 128, 'tstamp' => time(), 'type' => 'text', 'text' => '<p>Secret</p>']);

                $runner->assert('not_found' === $this->error($editorRunner->call('content_patch', ['id' => $foreignContent, 'search' => 'Secret', 'replace' => 'x'])), 'content_patch (editor) outside the page mount returns not_found without revealing text');
                $runner->assert('not_found' === $this->error($editorRunner->call('content_create', ['parent_id' => $foreignArticle, 'fields' => ['type' => 'text', 'text' => 'x']])), 'content_create (editor) outside the page mount returns not_found');
                $runner->assert('field_not_allowed' === $this->error($editorRunner->call('page_update', ['id' => $mount, 'fields' => ['pageTitle' => 'x']])), 'page_update (editor) of a field without permission is denied');
                $runner->assert(\in_array($this->error($editorRunner->call('page_move', ['id' => $mount, 'parent_id' => $foreign])), ['permission_denied', 'not_found'], true), 'page_move (editor) to a parent outside the mount is denied');
            },
        );
    }

    /**
     * @return list<int>
     */
    private function childIds(string $table, int $pid): array
    {
        $sql = 'tl_content' === $table ? "SELECT id FROM tl_content WHERE pid = ? AND ptable = 'tl_article' ORDER BY sorting" : \sprintf('SELECT id FROM %s WHERE pid = ? ORDER BY sorting', $table);

        return array_map('intval', $this->connection->fetchFirstColumn($sql, [$pid]));
    }

    private function value(string $table, int $id, string $field): mixed
    {
        return $this->connection->fetchOne(\sprintf('SELECT %s FROM %s WHERE id = ?', $this->connection->quoteIdentifier($field), $table), [$id]);
    }

    private function count(string $table): int
    {
        return (int) $this->connection->fetchOne(\sprintf('SELECT COUNT(*) FROM %s', $table));
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
