<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Faq\FaqEntities;
use ThDsgn\ContaoMcpBundle\Tool\News\NewsEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * News archives, news items, FAQ categories and questions: administrator, editor
 * with one archive and one category, user without the modules.
 */
final class NewsFaqSmokeSection implements SmokeSectionInterface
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
        return 'news and FAQ';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;

        $hasNews = $this->extensions->has(NewsEntities::BUNDLE);
        $hasFaq = $this->extensions->has(FaqEntities::BUNDLE);

        if (!$hasNews) {
            $runner->assert('extension_not_available' === $this->error($runner->call('news_list')), 'news_list without the news bundle returns extension_not_available');
        }

        if (!$hasFaq) {
            $runner->assert('extension_not_available' === $this->error($runner->call('faq_list')), 'faq_list without the FAQ bundle returns extension_not_available');
        }

        if (!$hasNews || !$hasFaq) {
            return;
        }

        $title = 'MCP smoke %s '.$f->suffix;

        try {
            $ownArchive = $f->insert('tl_news_archive', ['tstamp' => time(), 'title' => \sprintf($title, 'own')]);
            $foreignArchive = $f->insert('tl_news_archive', ['tstamp' => time(), 'title' => \sprintf($title, 'foreign')]);
            $foreignNews = $f->insert('tl_news', ['pid' => $foreignArchive, 'tstamp' => time(), 'headline' => 'Foreign news', 'alias' => 'mcp-smoke-foreign-'.$f->suffix, 'date' => time(), 'time' => time()]);
            $ownCategory = $f->insert('tl_faq_category', ['tstamp' => time(), 'title' => \sprintf($title, 'own'), 'headline' => 'FAQ']);
            $foreignCategory = $f->insert('tl_faq_category', ['tstamp' => time(), 'title' => \sprintf($title, 'foreign'), 'headline' => 'FAQ']);

            $this->administrator($runner, $ownArchive, $ownCategory);
            $this->editor($runner, $ownArchive, $foreignArchive, $foreignNews, $ownCategory, $foreignCategory);
        } finally {
            $like = \sprintf($title, '%');

            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_news_archive WHERE title LIKE ?', [$like]) as $archive) {
                $this->connection->executeStatement("DELETE FROM tl_content WHERE ptable = 'tl_news' AND pid IN (SELECT id FROM tl_news WHERE pid = ?)", [(int) $archive]);
                $this->connection->executeStatement("DELETE FROM tl_version WHERE fromTable = 'tl_news' AND pid IN (SELECT id FROM tl_news WHERE pid = ?)", [(int) $archive]);
                $this->connection->delete('tl_news', ['pid' => (int) $archive]);
                $this->connection->delete('tl_news_archive', ['id' => (int) $archive]);
            }

            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_faq_category WHERE title LIKE ?', [$like]) as $category) {
                $this->connection->executeStatement("DELETE FROM tl_version WHERE fromTable = 'tl_faq' AND pid IN (SELECT id FROM tl_faq WHERE pid = ?)", [(int) $category]);
                $this->connection->delete('tl_faq', ['pid' => (int) $category]);
                $this->connection->delete('tl_faq_category', ['id' => (int) $category]);
            }

            $f->cleanup();
        }
    }

    private function administrator(SmokeRunner $runner, int $archive, int $category): void
    {
        $f = $this->fixtures;

        $created = $runner->call('news_archive_create', ['fields' => ['title' => 'MCP smoke created '.$f->suffix]]);
        $runner->assert(!$created->isError && \is_int($created->data['id'] ?? null), 'news_archive_create creates an archive');

        $news = $runner->call('news_create', ['archive_id' => $archive, 'fields' => ['headline' => 'Smoke news', 'date' => '2030-06-01', 'time' => '14:30', 'teaser' => '<p>Teaser</p>', 'published' => true]]);
        $newsId = (int) ($news->data['id'] ?? 0);
        $runner->assert(!$news->isError && '2030-06-01 14:30' === date('Y-m-d H:i', (int) $this->connection->fetchOne('SELECT date FROM tl_news WHERE id = ?', [$newsId])), 'news_create combines date and time like the back end');

        $default = $runner->call('news_create', ['archive_id' => $archive, 'fields' => ['headline' => 'Smoke news today']]);
        $runner->assert(!$default->isError && date('Y-m-d') === date('Y-m-d', (int) $this->connection->fetchOne('SELECT date FROM tl_news WHERE id = ?', [(int) ($default->data['id'] ?? 0)])), 'news_create dates new items today by default');

        $range = $runner->call('news_list', ['archive_id' => $archive, 'from' => '2030-05-01', 'to' => '2030-06-30']);
        $runner->assert(!$range->isError && [$newsId] === $runner->idsOf($range->data), 'news_list filters by date range');

        $get = $runner->call('news_get', ['id' => $newsId]);
        $runner->assert(!$get->isError && '14:30' === ($get->data['time'] ?? null) && $archive === ($get->data['archive']['id'] ?? null), 'news_get returns the item with its archive');

        $content = $runner->call('content_create', ['parent_id' => $newsId, 'parent_table' => 'tl_news', 'fields' => ['type' => 'text', 'text' => '<p>Full text</p>']]);
        $dry = $runner->call('news_delete', ['id' => $newsId, 'dry_run' => true]);
        $runner->assert(!$content->isError && !$dry->isError && 2 === ($dry->data['deleted_count'] ?? null), 'news_delete dry run includes the content elements');

        $first = $runner->call('faq_create', ['category_id' => $category, 'fields' => ['question' => 'Second?', 'answer' => '<p>Yes.</p>']]);
        $top = $runner->call('faq_create', ['category_id' => $category, 'position' => 'first', 'fields' => ['question' => 'First?', 'answer' => '<p>Yes.</p>', 'published' => true]]);

        $list = $runner->call('faq_list', ['category_id' => $category]);

        $runner->assert(!$first->isError && !$top->isError && ['First?', 'Second?'] === array_column($list->data['items'] ?? [], 'question'), 'faq_create places questions at the requested position');

        $runner->assert('validation_failed' === $this->error($runner->call('faq_create', ['category_id' => $category, 'fields' => ['question' => 'No answer']])), 'faq_create without answer is rejected');

        $update = $runner->call('faq_update', ['id' => (int) ($first->data['id'] ?? 0), 'fields' => ['answer' => '<p>Changed.</p>']]);
        $runner->assert(!$update->isError && '<p>Changed.</p>' === ($runner->call('faq_get', ['id' => (int) ($first->data['id'] ?? 0)])->data['answer'] ?? null), 'faq_update changes the answer');

        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $deleted = $runner->call('faq_delete', ['id' => (int) ($first->data['id'] ?? 0)]);
        $runner->assert(!$deleted->isError && (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_undo WHERE id > ? AND fromTable = 'tl_faq'", [$undo]) > 0, 'faq_delete stores the question in the undo list');
        $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_faq'", [$undo]);
    }

    private function editor(SmokeRunner $runner, int $ownArchive, int $foreignArchive, int $foreignNews, int $ownCategory, int $foreignCategory): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'News editor root', ['dns' => 'mcp-news-'.$f->suffix.'.invalid', 'published' => 0]);

        $editor = $f->editor(
            'newsfaq',
            $page,
            ['news', 'faq'],
            allowedFields: ['tl_news::headline', 'tl_news::teaser', 'tl_faq::question', 'tl_faq::answer'],
            cud: ['tl_news::create', 'tl_news::update', 'tl_news::delete', 'tl_faq::create', 'tl_faq::update', 'tl_faq::delete'],
            groupFields: ['news' => serialize([$ownArchive]), 'faqs' => serialize([$ownCategory])],
        );

        $without = $f->editor('nonews', $page, ['page'], groupFields: ['news' => serialize([$ownArchive]), 'faqs' => serialize([$ownCategory])]);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $ownArchive, $foreignArchive, $foreignNews, $ownCategory, $foreignCategory): void {
                $archives = $editorRunner->call('news_archive_list', ['q' => 'MCP smoke']);
                $runner->assert(!$archives->isError && [$ownArchive] === $runner->idsOf($archives->data), 'news_archive_list (editor) shows only the allowed archives');

                $created = $editorRunner->call('news_create', ['archive_id' => $ownArchive, 'fields' => ['headline' => 'Editor news', 'teaser' => '<p>x</p>']]);

                $runner->assert(!$created->isError, 'news_create (editor) works in an allowed archive');
                $runner->assert('not_found' === $this->error($editorRunner->call('news_create', ['archive_id' => $foreignArchive, 'fields' => ['headline' => 'x']])), 'news_create (editor) in a foreign archive returns not_found');
                $runner->assert('not_found' === $this->error($editorRunner->call('news_get', ['id' => $foreignNews])), 'news_get (editor) of a foreign item returns not_found');
                $runner->assert('field_not_allowed' === $this->error($editorRunner->call('news_update', ['id' => (int) ($created->data['id'] ?? 0), 'fields' => ['subheadline' => 'x']])), 'news_update (editor) of a field without permission returns field_not_allowed');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('news_archive_delete', ['id' => $ownArchive, 'dry_run' => true])), 'news_archive_delete (editor) without permission is denied');

                $runner->assert(!$editorRunner->call('faq_create', ['category_id' => $ownCategory, 'fields' => ['question' => 'Editor?', 'answer' => '<p>Yes.</p>']])->isError, 'faq_create (editor) works in an allowed category');
                $runner->assert('not_found' === $this->error($editorRunner->call('faq_list', ['category_id' => $foreignCategory])), 'faq_list (editor) of a foreign category returns not_found');
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('news_list')), 'news_list without the news module is denied');
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('faq_list')), 'faq_list without the FAQ module is denied');
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
