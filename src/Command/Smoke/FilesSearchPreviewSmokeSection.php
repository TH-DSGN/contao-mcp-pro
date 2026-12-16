<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Dbafs;
use Contao\Search;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Reading files (file mounts), the search index and the page preview.
 */
final class FilesSearchPreviewSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly string $projectDir,
        private readonly string $uploadPath,
    ) {
    }

    public function getName(): string
    {
        return 'files, search and preview';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $this->framework->initialize();

        $filesystem = new Filesystem();
        $base = $this->uploadPath.'/mcp-smoke-'.$f->suffix;
        $searchUrl = 'https://mcp-smoke-'.$f->suffix.'.invalid/search-test';

        try {
            // Files: one mounted folder with an image, one foreign folder
            $filesystem->mkdir([Path::join($this->projectDir, $base, 'mounted'), Path::join($this->projectDir, $base, 'foreign')]);
            $image = imagecreatetruecolor(40, 30);
            imagejpeg($image, Path::join($this->projectDir, $base, 'mounted/photo.jpg'));

            $filesystem->dumpFile(Path::join($this->projectDir, $base, 'foreign/secret.txt'), 'secret');

            foreach (['mounted/photo.jpg', 'foreign/secret.txt'] as $file) {
                $this->framework->getAdapter(Dbafs::class)->addResource($base.'/'.$file);
            }

            $mountUuid = $this->connection->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', [$base.'/mounted']);

            // Pages: root with layout, an unpublished page with an article and a hidden element
            $theme = $f->insert('tl_theme', ['tstamp' => time(), 'name' => 'MCP smoke '.$f->suffix]);
            $layout = $f->insert('tl_layout', ['pid' => $theme, 'tstamp' => time(), 'name' => 'MCP smoke', 'rows' => '1rw', 'cols' => '1cl', 'modules' => serialize([['mod' => '0', 'col' => 'main', 'enable' => '1']])]);
            $root = $f->page(0, 'root', 'MCP smoke root', ['dns' => 'mcp-smoke-'.$f->suffix.'.invalid', 'language' => 'en', 'fallback' => 1, 'includeLayout' => 1, 'layout' => $layout]);
            $mounted = $f->page($root, 'regular', 'Mounted', ['published' => 0]);
            $other = $f->page($root, 'regular', 'Other', ['sorting' => 256]);
            $article = $f->insert('tl_article', ['pid' => $mounted, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Preview article', 'alias' => 'mcp-smoke-'.$f->suffix.'-p', 'inColumn' => 'main', 'published' => 1]);
            $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'sorting' => 128, 'tstamp' => time(), 'type' => 'text', 'headline' => serialize(['value' => 'Hidden preview headline', 'unit' => 'h2']), 'text' => '<p>Only visible in the preview.</p>', 'invisible' => 1]);

            $editor = $f->editor('files', $mounted, ['page', 'article', 'files'], fileMounts: [(string) $mountUuid]);

            // Search index: one document on each page
            $GLOBALS['TL_LANGUAGE'] = 'en';

            $search = $this->framework->getAdapter(Search::class);
            $search->indexPage(['url' => $searchUrl, 'content' => '<html><head><title>Smoke</title></head><body><main><h1>Smoke</h1><p>Quokkasmoke in the mounted page.</p></main></body></html>', 'pid' => $mounted, 'title' => 'Smoke search', 'language' => 'en', 'protected' => 0, 'groups' => [], 'meta' => []]);
            $search->indexPage(['url' => $searchUrl.'-other', 'content' => '<html><head><title>Smoke</title></head><body><main><p>Quokkasmoke elsewhere.</p></main></body></html>', 'pid' => $other, 'title' => 'Smoke other', 'language' => 'en', 'protected' => 0, 'groups' => [], 'meta' => []]);

            // Administrator
            $list = $runner->call('files_list', ['folder' => $base]);
            $runner->assert(!$list->isError && ['folder', 'folder'] === array_column($list->data['items'] ?? [], 'type'), 'files_list lists the subfolders of a folder');

            $file = $runner->call('file_get', ['file' => $base.'/mounted/photo.jpg']);
            $runner->assert(!$file->isError && 40 === ($file->data['width'] ?? null) && StringUtil::binToUuid((string) $this->connection->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', [$base.'/mounted/photo.jpg'])) === ($file->data['uuid'] ?? null), 'file_get returns UUID and image size');

            $found = $runner->call('files_search', ['q' => 'secret', 'folder' => $base]);

            $runner->assert(!$found->isError && 1 === ($found->data['total'] ?? null), 'files_search finds a file by name');

            $runner->assert('not_found' === ($runner->call('file_get', ['file' => $base.'/../../.env'])->data['error'] ?? null), 'file_get rejects paths outside the upload folder');

            $results = $runner->call('search_query', ['q' => 'quokkasmoke']);
            $runner->assert(!$results->isError && 2 === ($results->data['total'] ?? null), 'search_query finds indexed pages');

            $status = $runner->call('search_index_status');
            $runner->assert(!$status->isError && ($status->data['documents'] ?? 0) >= 2, 'search_index_status counts the documents');

            $preview = $runner->call('page_preview', ['id' => $mounted]);
            $runner->assert(!$preview->isError && str_contains((string) ($preview->data['text'] ?? ''), 'Hidden preview headline'), 'page_preview renders unpublished pages and elements');

            // Editor with page mount and file mount
            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                static function () use ($editorRunner, $runner, $base, $mounted, $other): void {
                    $top = $editorRunner->call('files_list');

                    $runner->assert(!$top->isError && [$base.'/mounted'] === array_column($top->data['items'] ?? [], 'path'), 'files_list (editor) starts at the file mount');
                    $runner->assert('not_found' === ($editorRunner->call('file_get', ['file' => $base.'/foreign/secret.txt'])->data['error'] ?? null), 'file_get (editor) outside the file mount returns not_found');
                    $runner->assert(0 === ($editorRunner->call('files_search', ['q' => 'secret'])->data['total'] ?? null), 'files_search (editor) skips files outside the file mount');

                    $results = $editorRunner->call('search_query', ['q' => 'quokkasmoke']);

                    $runner->assert([$mounted] === array_column($results->data['items'] ?? [], 'page_id'), 'search_query (editor) only returns pages in the page mount');

                    $runner->assert(!$editorRunner->call('page_preview', ['id' => $mounted])->isError, 'page_preview (editor) works in the page mount');
                    $runner->assert('not_found' === ($editorRunner->call('page_preview', ['id' => $other])->data['error'] ?? null), 'page_preview (editor) outside the page mount returns not_found');
                },
            );
        } finally {
            $search = $this->framework->getAdapter(Search::class);
            $search->removeEntry($searchUrl);
            $search->removeEntry($searchUrl.'-other');

            foreach ($this->connection->fetchFirstColumn('SELECT path FROM tl_files WHERE path LIKE ? ORDER BY LENGTH(path) DESC', [$base.'%']) as $path) {
                $this->connection->delete('tl_files', ['path' => $path]);
            }

            $filesystem->remove(Path::join($this->projectDir, $base));
            $f->cleanup();
        }
    }
}
