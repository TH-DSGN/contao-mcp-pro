<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\News\NewsEntities;
use ThDsgn\ContaoMcpBundle\Tool\NewsCategory\NewsCategoryEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * News categories: tree, assignment to news items, usage check; administrator,
 * editor who may only read them, user without the news module.
 */
final class NewsCategorySmokeSection implements SmokeSectionInterface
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
        return 'news categories';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(NewsEntities::BUNDLE) || !$this->extensions->has(NewsCategoryEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('news_category_list')), 'news_category_list without the extension returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $title = 'MCP smoke '.$f->suffix;

        try {
            $dry = $runner->call('news_category_create', ['fields' => ['title' => $title], 'dry_run' => true]);
            $runner->assert(!$dry->isError && [] === $this->ids($title), 'news_category_create dry run stores nothing');

            $parent = $this->create($runner, ['fields' => ['title' => $title.' A', 'published' => true]]);
            $child = $this->create($runner, ['parent_id' => $parent, 'fields' => ['title' => $title.' B']]);
            $other = $this->create($runner, ['position' => 'first', 'fields' => ['title' => $title.' C']]);
            $runner->assert($parent > 0 && $child > 0 && $other > 0 && '' !== (string) $this->connection->fetchOne('SELECT alias FROM tl_news_category WHERE id = ?', [$parent]), 'news_category_create creates categories with an alias');

            $list = $runner->call('news_category_list', ['q' => $title, 'filters' => ['parent_id' => $parent]]);
            $runner->assert(!$list->isError && [$child] === $runner->idsOf($list->data), 'news_category_list filters by parent');

            $updated = $runner->call('news_category_update', ['id' => $child, 'fields' => ['frontendTitle' => 'Shown']]);

            $runner->assert(!$updated->isError && 'Shown' === ($runner->call('news_category_get', ['id' => $child])->data['frontendTitle'] ?? null), 'news_category_update changes a category');

            $runner->assert('validation_failed' === $this->error($runner->call('news_category_move', ['id' => $parent, 'parent_id' => $child, 'dry_run' => true])), 'news_category_move refuses a move into its own subcategory');
            $runner->assert(!$runner->call('news_category_move', ['id' => $other, 'parent_id' => $parent, 'position' => 'first'])->isError && $parent === (int) $this->connection->fetchOne('SELECT pid FROM tl_news_category WHERE id = ?', [$other]), 'news_category_move moves a category');

            $archive = $f->insert('tl_news_archive', ['tstamp' => time(), 'title' => $title]);
            $news = $f->insert('tl_news', ['pid' => $archive, 'tstamp' => time(), 'headline' => 'Categories', 'alias' => 'mcp-smoke-cat-'.$f->suffix, 'date' => time(), 'time' => time()]);

            $dry = $runner->call('news_update', ['id' => $news, 'fields' => ['categories' => [$child]], 'dry_run' => true]);
            $runner->assert(!$dry->isError && [$child] === array_column($dry->data['changes']['categories']['new'] ?? [], 'id') && [] === $this->categories($news), 'news_update dry run shows the new categories and stores nothing');

            $set = $runner->call('news_update', ['id' => $news, 'fields' => ['categories' => [$child, $other]]]);
            $runner->assert(!$set->isError && $this->sorted([$child, $other]) === $this->categories($news), 'news_update assigns categories');

            $read = $runner->call('news_get', ['id' => $news])->data['categories'] ?? null;
            $runner->assert(\is_array($read) && $this->sorted([$child, $other]) === array_column($read, 'id') && \in_array($title.' B', array_column($read, 'title'), true), 'news_get shows the categories with their titles');

            $same = $runner->call('news_update', ['id' => $news, 'fields' => ['categories' => $read]]);
            $runner->assert(!$same->isError && false === ($same->data['changed'] ?? null), 'categories can be written back as they were read');

            $less = $runner->call('news_update', ['id' => $news, 'fields' => ['categories' => [$child, $child]]]);

            $runner->assert(!$less->isError && [$child] === $this->categories($news), 'news_update replaces the categories');

            $runner->assert('validation_failed' === $this->error($runner->call('news_update', ['id' => $news, 'fields' => ['categories' => [2147483000]]])) && [$child] === $this->categories($news), 'news_update refuses a category that does not exist');
            $runner->assert([$news] === $runner->idsOf($runner->call('news_list', ['category_id' => $child])->data), 'news_list filters by category');

            $runner->assert('blocked_by_usage' === $this->error($runner->call('news_category_delete', ['id' => $parent])), 'news_category_delete is blocked while a news item uses a subcategory');

            $this->editor($runner, $archive, $news, $child, $other);

            $empty = $runner->call('news_update', ['id' => $news, 'fields' => ['categories' => []]]);

            $runner->assert(!$empty->isError && [] === $this->categories($news), 'news_update removes all categories');
            $runner->assert(!$runner->call('news_category_delete', ['id' => $parent])->isError && [] === $this->ids($title), 'news_category_delete deletes the category with its subcategories');
        } finally {
            foreach ($this->ids($title) as $id) {
                $this->connection->delete('tl_news_category', ['id' => $id]);
                $this->connection->delete('tl_news_categories', ['category_id' => $id]);
            }

            $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_news_category'", [$undo]);

            $f->cleanup();
        }
    }

    private function editor(SmokeRunner $runner, int $archive, int $news, int $child, int $other): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'Category editor root', ['dns' => 'mcp-categories-'.$f->suffix.'.invalid', 'published' => 0]);

        $groupFields = ['news' => serialize([$archive]), 'newscategories_roots' => serialize([$child])];

        $editor = $f->editor('categories', $page, ['news'], allowedFields: ['tl_news::headline', 'tl_news::categories'], cud: ['tl_news::update'], groupFields: $groupFields);
        $reader = $f->editor('nocategories', $page, ['news'], allowedFields: ['tl_news::headline'], cud: ['tl_news::update'], groupFields: $groupFields);
        $without = $f->editor('nonewsmodule', $page, ['page']);

        $run = fn (mixed $user, \Closure $checks): mixed => $this->securityContext->runAs($user, static fn (): mixed => $checks(new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'))));

        $run(
            $editor,
            function (SmokeRunner $as) use ($runner, $news, $child, $other): void {
                $runner->assert([$child] === $runner->idsOf($as->call('news_category_list')->data), 'news_category_list (editor) shows only the allowed categories');
                $runner->assert('permission_denied' === $this->error($as->call('news_category_update', ['id' => $child, 'fields' => ['title' => 'x']])), 'news_category_update (editor) needs the permission to manage categories');
                $runner->assert('permission_denied' === $this->error($as->call('news_category_create', ['fields' => ['title' => 'x']])), 'news_category_create (editor) needs the permission to manage categories');
                $runner->assert('validation_failed' === $this->error($as->call('news_update', ['id' => $news, 'fields' => ['categories' => [$child, $other]]])), 'news_update (editor) refuses a category that is not allowed');
                $runner->assert(!$as->call('news_update', ['id' => $news, 'fields' => ['categories' => []], 'dry_run' => true])->isError, 'news_update (editor) may change the categories with the field permission');
            },
        );

        $run(
            $reader,
            function (SmokeRunner $as) use ($runner, $news, $child): void {
                $runner->assert('field_not_allowed' === $this->error($as->call('news_update', ['id' => $news, 'fields' => ['categories' => []]])), 'news_update (editor) without the field permission cannot change the categories');
                $runner->assert(!$as->call('news_update', ['id' => $news, 'fields' => ['categories' => [$child]]])->isError, 'unchanged categories need no field permission');
            },
        );

        $run(
            $without,
            function (SmokeRunner $as) use ($runner): void {
                $runner->assert('permission_denied' === $this->error($as->call('news_category_list')), 'news_category_list without the news module is denied');
            },
        );
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function create(SmokeRunner $runner, array $arguments): int
    {
        return (int) ($runner->call('news_category_create', $arguments)->data['id'] ?? 0);
    }

    /**
     * @return list<int>
     */
    private function ids(string $title): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_news_category WHERE title LIKE ?', [$title.'%']));
    }

    /**
     * @return list<int>
     */
    private function categories(int $news): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT category_id FROM tl_news_categories WHERE news_id = ? ORDER BY category_id', [$news]));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
