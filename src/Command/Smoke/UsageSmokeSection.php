<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * The usage check: usage_find, and deleting, moving and renaming refused while
 * something still points to the record or file.
 */
final class UsageSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly ContaoFramework $framework,
        private readonly Connection $connection,
        private readonly string $projectDir,
        private readonly string $uploadPath,
    ) {
    }

    public function getName(): string
    {
        return 'usage check';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $this->framework->initialize();
        $base = $this->uploadPath.'/mcp-usage-'.$f->suffix;
        $root = null;

        try {
            $root = $f->page(0, 'root', 'MCP usage '.$f->suffix, ['dns' => 'usage-'.$f->suffix.'.example', 'fallback' => '1', 'language' => 'en']);
            $this->records($runner, $root);
            $this->files($runner, $root, $base);
        } finally {
            if (null !== $root) {
                $f->trackSubtree($root);
            }

            foreach ($this->connection->fetchFirstColumn('SELECT path FROM tl_files WHERE path LIKE ? ORDER BY LENGTH(path) DESC', [$base.'%']) as $path) {
                $this->connection->delete('tl_files', ['path' => $path]);
            }

            (new Filesystem())->remove(Path::join($this->projectDir, $base));
            $f->cleanup();
        }
    }

    private function records(SmokeRunner $runner, int $root): void
    {
        $f = $this->fixtures;
        $title = 'MCP usage '.$f->suffix;

        $target = $f->page($root, 'regular', $title.' target', ['alias' => 'mcp-usage-target-'.$f->suffix]);
        $child = $f->page($target, 'regular', $title.' child');
        $source = $f->page($root, 'regular', $title.' source');
        $article = $f->insert('tl_article', ['pid' => $source, 'tstamp' => time(), 'title' => $title.' article', 'inColumn' => 'main', 'published' => '1']);
        $linking = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'text', 'text' => '<p>See {{link::mcp-usage-target-'.$f->suffix.'}} and {{link_url::'.$child.'|absolute}}.</p>']);

        // A redirect inside the deleted subtree does not count
        $f->insert('tl_page', ['pid' => $target, 'tstamp' => time(), 'type' => 'forward', 'title' => $title.' forward', 'alias' => 'mcp-usage-forward-'.$f->suffix, 'jumpTo' => $target, 'published' => '1']);

        $usages = $runner->call('usage_find', ['table' => 'tl_page', 'id' => $target]);
        $found = $this->found($usages);
        $runner->assert(!$usages->isError && \in_array('tl_content.'.$linking, $found, true) && 2 === ($usages->data['count'] ?? null), 'usage_find finds insert tags by alias and of subpages, not references inside the subtree');

        $blocked = $runner->call('page_delete', ['id' => $target]);
        $runner->assert('blocked_by_usage' === $this->error($blocked) && str_contains((string) ($blocked->data['message'] ?? ''), (string) $linking) && str_contains((string) ($blocked->data['hint'] ?? ''), 'ask') && 1 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_page WHERE id = ?', [$target]), 'page_delete is refused while a text links to the page and names it');

        $ignored = $runner->call('page_delete', ['id' => $target, 'dry_run' => true, 'ignore_references' => true]);
        $runner->assert(!$ignored->isError, 'page_delete with ignore_references goes ahead');

        // Form in a content element and module in a layout
        $form = $f->insert('tl_form', ['tstamp' => time(), 'title' => $title.' form', 'alias' => 'mcp-usage-form-'.$f->suffix]);
        $formElement = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'form', 'form' => $form]);

        $runner->assert('blocked_by_usage' === $this->error($runner->call('form_delete', ['id' => $form, 'dry_run' => true])), 'form_delete is refused while a content element shows the form');
        $this->connection->delete('tl_content', ['id' => $formElement]);
        $runner->assert(!$runner->call('form_delete', ['id' => $form, 'dry_run' => true])->isError, 'form_delete works once nothing uses the form');

        $theme = $f->insert('tl_theme', ['tstamp' => time(), 'name' => $title.' theme']);
        $module = $f->insert('tl_module', ['pid' => $theme, 'tstamp' => time(), 'name' => $title.' navigation', 'type' => 'navigation']);
        $layout = $f->insert('tl_layout', ['pid' => $theme, 'tstamp' => time(), 'name' => $title.' layout', 'modules' => serialize([['mod' => '0', 'col' => 'main', 'enable' => '1'], ['mod' => (string) $module, 'col' => 'header', 'enable' => '1']])]);
        $insertModule = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'html', 'html' => '{{insert_module::'.$module.'}}']);

        $found = $this->found($runner->call('usage_find', ['table' => 'tl_module', 'id' => $module]));
        $runner->assert(\in_array('tl_layout.'.$layout, $found, true) && \in_array('tl_content.'.$insertModule, $found, true), 'usage_find finds modules in layouts and in insert tags');

        $found = $this->found($runner->call('usage_find', ['table' => 'tl_theme', 'id' => $theme]));
        $runner->assert(\in_array('tl_content.'.$insertModule, $found, true) && !\in_array('tl_layout.'.$layout, $found, true), 'usage_find includes child records of a theme, but not references among them');
    }

    private function files(SmokeRunner $runner, int $root, string $base): void
    {
        $f = $this->fixtures;

        $folder = $runner->call('folder_create', ['name' => 'mcp-usage-'.$f->suffix]);
        $runner->assert(!$folder->isError, 'folder_create creates the usage test folder');

        (new Filesystem())->dumpFile(Path::join($this->projectDir, $base, 'logo.svg'), '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
        (new Filesystem())->dumpFile(Path::join($this->projectDir, $base, 'site.css'), '.logo { background: url("/'.$base.'/logo.svg"); }');
        $runner->call('dbafs_sync', ['path' => $base]);

        $uuid = $this->connection->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', [$base.'/logo.svg']);
        $runner->assert(\is_string($uuid), 'dbafs_sync registers the usage test files');

        $article = $f->insert('tl_article', ['pid' => $root, 'tstamp' => time(), 'title' => 'MCP usage files', 'inColumn' => 'main']);
        $image = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'image', 'singleSRC' => $uuid]);

        $usages = $runner->call('usage_find', ['file' => $base.'/logo.svg']);
        $found = $this->found($usages);

        $runner->assert(\in_array('tl_content.'.$image, $found, true) && \in_array('file:'.$base.'/site.css', $found, true), 'usage_find finds file pickers and paths in style sheets');

        $runner->assert('blocked_by_usage' === $this->error($runner->call('file_delete', ['file' => $base.'/logo.svg', 'dry_run' => true])), 'file_delete is refused while an image element uses the file');

        // Moving keeps the UUID, only the path in the style sheet breaks
        $renamed = $runner->call('file_rename', ['file' => $base.'/logo.svg', 'new_name' => 'brand.svg', 'dry_run' => true]);
        $runner->assert('blocked_by_usage' === $this->error($renamed) && str_contains((string) ($renamed->data['message'] ?? ''), 'site.css') && !str_contains((string) ($renamed->data['message'] ?? ''), 'tl_content'), 'file_rename is refused only because of the path in the style sheet');

        (new Filesystem())->dumpFile(Path::join($this->projectDir, $base, 'site.css'), '.logo { background: url("/'.StringUtil::binToUuid($uuid).'"); }');
        $runner->assert(!$runner->call('file_rename', ['file' => $base.'/logo.svg', 'new_name' => 'brand.svg', 'dry_run' => true])->isError, 'file_rename works when only UUIDs point to the file');
    }

    /**
     * @return list<string> "table.id" or "file:path"
     */
    private function found(ToolOutcome $outcome): array
    {
        return array_values(array_map(static fn (array $usage): string => isset($usage['path']) ? 'file:'.$usage['path'] : $usage['table'].'.'.$usage['id'], $outcome->data['usages'] ?? $outcome->data['details']['usages'] ?? []));
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
