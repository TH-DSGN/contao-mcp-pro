<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Reading pages, articles and content elements as administrator and as an editor
 * with a page mount.
 */
final class ArticleContentSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
    ) {
    }

    public function getName(): string
    {
        return 'articles and content';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;

        try {
            $root = $f->page(0, 'root', 'MCP smoke root', ['dns' => 'mcp-smoke-'.$f->suffix.'.invalid', 'language' => 'en', 'published' => 0]);
            $mounted = $f->page($root, 'regular', 'Mounted');
            $other = $f->page($root, 'regular', 'Other', ['sorting' => 256]);

            // Set up the users first: the voters cache page permissions per request
            $editor = $f->editor('reader', $mounted, ['page', 'article']);
            $noArticles = $f->editor('pagesonly', $mounted, ['page'], ownsPage: false);
            $article = $f->insert('tl_article', ['pid' => $mounted, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Smoke article', 'alias' => 'mcp-smoke-'.$f->suffix.'-a', 'inColumn' => 'main', 'published' => 1]);
            $foreignArticle = $f->insert('tl_article', ['pid' => $other, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Foreign article', 'alias' => 'mcp-smoke-'.$f->suffix.'-b', 'inColumn' => 'main', 'published' => 1]);
            $headline = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'sorting' => 128, 'tstamp' => time(), 'type' => 'headline', 'headline' => serialize(['value' => 'Smoke headline', 'unit' => 'h1'])]);
            $text = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'sorting' => 256, 'tstamp' => time(), 'type' => 'text', 'headline' => serialize(['value' => '', 'unit' => 'h2']), 'text' => '<p>Smoke <b>text</b></p>', 'invisible' => 1]);
            $foreignContent = $f->insert('tl_content', ['pid' => $foreignArticle, 'ptable' => 'tl_article', 'sorting' => 128, 'tstamp' => time(), 'type' => 'text', 'text' => '<p>Foreign</p>']);

            $page = $runner->call('page_get', ['id' => $mounted]);
            $runner->assert(!$page->isError && 1 === ($page->data['article_count'] ?? null) && [$root] === array_column($page->data['path'] ?? [], 'id'), 'page_get returns the page with path and article count');

            $articles = $runner->call('article_list', ['page_id' => $mounted]);
            $runner->assert(!$articles->isError && [$article] === $runner->idsOf($articles->data), 'article_list lists the articles of a page');

            $articleGet = $runner->call('article_get', ['id' => $article]);
            $runner->assert(!$articleGet->isError && 'main' === ($articleGet->data['inColumn'] ?? null) && 2 === ($articleGet->data['content_count'] ?? null), 'article_get returns the article with its content count');

            $contents = $runner->call('content_list', ['pid' => $article]);

            $runner->assert(!$contents->isError && [$headline, $text] === $runner->idsOf($contents->data), 'content_list lists the elements in back end order');
            $runner->assert('Smoke text' === ($contents->data['items'][1]['excerpt'] ?? null) && false === ($contents->data['items'][1]['published'] ?? null), 'content_list returns excerpt and published state');

            $contentGet = $runner->call('content_get', ['id' => $headline]);

            $runner->assert(!$contentGet->isError && ['value' => 'Smoke headline', 'unit' => 'h1'] === ($contentGet->data['headline'] ?? null), 'content_get returns structured field values');
            $runner->assert(\in_array('headline', $contentGet->data['_untrusted_fields'] ?? [], true), 'content_get marks editorial text as untrusted');

            // Contao 5.7+ stores fields without a column of their own in tl_content.jsonData
            if (isset($GLOBALS['TL_DCA']['tl_content']['fields']['serverPagination']['targetColumn'])) {
                $gallery = $f->insert('tl_content', ['pid' => $foreignArticle, 'ptable' => 'tl_article', 'sorting' => 256, 'tstamp' => time(), 'type' => 'gallery']);
                $update = static fn (bool $value, bool $dryRun = false): array => $runner->call('content_update', ['id' => $gallery, 'fields' => ['serverPagination' => $value], 'dry_run' => $dryRun])->data;
                $stored = static fn (): mixed => $runner->call('content_get', ['id' => $gallery])->data['serverPagination'] ?? null;

                $set = $update(true);

                $runner->assert(true === ($set['changes']['serverPagination']['new'] ?? null) && true === $stored(), 'content_update reports and stores a virtual field');
                $runner->assert(false === ($update(true)['changed'] ?? null), 'content_update with the same value of a virtual field changes nothing');
                $runner->assert(['old' => true, 'new' => false] === ($update(false, true)['changes']['serverPagination'] ?? null) && true === $stored(), 'content_update dry run shows the old and new value of a virtual field');
                $runner->assert(true === ($update(false)['changed'] ?? null) && false === $stored(), 'content_update clears a virtual field');

                $restore = $runner->call('version_restore', ['table' => 'tl_content', 'id' => $gallery, 'version' => 2]);
                $runner->assert(!$restore->isError && true === ($restore->data['changes']['serverPagination']['new'] ?? null) && true === $stored(), 'version_restore restores and reports a virtual field');
            }

            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
            $pagesOnlyRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($noArticles, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                static function () use ($editorRunner, $runner, $article, $foreignArticle, $headline, $foreignContent): void {
                    $list = $editorRunner->call('article_list');
                    $ids = $list->isError ? [] : $runner->idsOf($list->data);

                    $runner->assert(\in_array($article, $ids, true) && !\in_array($foreignArticle, $ids, true), 'article_list (editor) only lists articles in the page mount');

                    $runner->assert(!$editorRunner->call('content_get', ['id' => $headline])->isError, 'content_get (editor) reads elements in the page mount');
                    $runner->assert('not_found' === ($editorRunner->call('content_get', ['id' => $foreignContent])->data['error'] ?? null), 'content_get (editor) outside the page mount returns not_found');
                    $runner->assert('not_found' === ($editorRunner->call('content_list', ['pid' => $foreignArticle])->data['error'] ?? null), 'content_list (editor) outside the page mount returns not_found');
                    $runner->assert('not_found' === ($editorRunner->call('article_get', ['id' => $foreignArticle])->data['error'] ?? null), 'article_get (editor) outside the page mount returns not_found');
                },
            );

            $this->securityContext->runAs(
                $noArticles,
                static function () use ($pagesOnlyRunner, $runner): void {
                    $runner->assert('permission_denied' === ($pagesOnlyRunner->call('article_list')->data['error'] ?? null), 'article_list without the articles module returns permission_denied');
                },
            );
        } finally {
            $f->cleanup();
        }
    }
}
