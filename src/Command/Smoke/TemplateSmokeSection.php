<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\CoreBundle\Framework\ContaoFramework;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Template\TemplateRepository;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;
use ThDsgn\ContaoMcpBundle\Writer\TemplateWriter;

/**
 * Templates: list, read, write with backup and syntax check, restore, rename with
 * usage check, and the permissions of administrators, users of the legacy
 * template editor and users without template access.
 */
final class TemplateSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly ContaoFramework $framework,
        private readonly TemplateRepository $repository,
        private readonly TemplateWriter $writer,
        private readonly string $projectDir,
    ) {
    }

    public function getName(): string
    {
        return 'templates';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $this->framework->initialize();
        $name = 'mcp_smoke_'.$f->suffix;
        $folder = 'mcp-smoke-'.$f->suffix;

        try {
            $this->administrator($runner, $name, $folder);
            $this->editors($runner, $folder);
        } finally {
            $filesystem = new Filesystem();
            $filesystem->remove([
                Path::join($this->projectDir, 'templates', $folder),
                Path::join($this->projectDir, 'templates/content_element/text/'.$name.'.html.twig'),
                Path::join($this->projectDir, 'templates/content_element/text/'.$name.'_renamed.html.twig'),
            ]);

            // Only the backups of the templates of this run
            foreach ($this->writer->backups() as $backup) {
                if (str_contains($backup['path'], $f->suffix)) {
                    $filesystem->remove(Path::join($this->projectDir, TemplateWriter::BACKUP_DIRECTORY, explode('/', $backup['backup'], 2)[0]));
                }
            }

            foreach (['templates/content_element/text', 'templates/content_element'] as $dir) {
                $dir = Path::join($this->projectDir, $dir);

                if (is_dir($dir) && [] === array_diff((array) scandir($dir), ['.', '..'])) {
                    $filesystem->remove($dir);
                }
            }

            $this->repository->refresh();
            $f->cleanup();
        }
    }

    private function administrator(SmokeRunner $runner, string $name, string $folder): void
    {
        $f = $this->fixtures;
        $variant = 'content_element/text/'.$name.'.html.twig';
        $identifier = 'content_element/text/'.$name;

        $core = $runner->call('template_get', ['identifier' => 'content_element/text']);
        $runner->assert(!$core->isError && str_contains((string) ($core->data['content'] ?? ''), '{%') && false === ($core->data['custom'] ?? null), 'template_get reads a template of Contao by identifier');

        $all = $runner->call('template_list', ['source' => 'all', 'q' => 'content_element/text', 'filters' => ['type' => 'twig']]);
        $runner->assert(!$all->isError && \in_array('content_element/text', array_column($all->data['items'] ?? [], 'identifier'), true), 'template_list with source "all" lists the templates of Contao');

        $source = "{% extends \"@Contao/content_element/text.html.twig\" %}\n{% block text %}<div class=\"highlight\">{{ parent() }}</div>{% endblock %}\n";

        $dry = $runner->call('template_write', ['path' => $variant, 'content' => $source, 'dry_run' => true]);
        $runner->assert(!$dry->isError && true === ($dry->data['created'] ?? null) && !is_file($this->path($variant)), 'template_write dry run writes nothing');

        $created = $runner->call('template_write', ['path' => $variant, 'content' => $source]);
        $runner->assert(!$created->isError && true === ($created->data['created'] ?? null) && \array_key_exists('backup', $created->data) && null === $created->data['backup'] && is_file($this->path($variant)), 'template_write creates a variant');

        $custom = $runner->call('template_list', ['q' => $name]);
        $runner->assert([$identifier] === array_column($custom->data['items'] ?? [], 'identifier'), 'template_list shows the new template with its identifier');

        $broken = $runner->call('template_write', ['path' => $variant, 'content' => "{% if %}\n"]);
        $runner->assert('validation_failed' === $this->error($broken) && $source === file_get_contents($this->path($variant)), 'template_write refuses a Twig syntax error and keeps the template');

        $changed = $runner->call('template_write', ['path' => $variant, 'content' => str_replace('highlight', 'highlight big', $source)]);
        $backup = (string) ($changed->data['backup'] ?? '');
        $runner->assert(!$changed->isError && '' !== $backup && $source === file_get_contents(Path::join($this->projectDir, TemplateWriter::BACKUP_DIRECTORY, $backup)), 'template_write backs up the previous version');

        $backups = $runner->call('template_backup_list', ['path' => $variant]);
        $runner->assert([$backup] === array_column($backups->data['items'] ?? [], 'backup'), 'template_backup_list lists the backup');

        $restored = $runner->call('template_backup_restore', ['backup' => $backup]);

        $runner->assert(!$restored->isError && $source === file_get_contents($this->path($variant)) && 2 === \count($runner->call('template_backup_list', ['path' => $variant])->data['items'] ?? []), 'template_backup_restore restores and backs up the current version');

        $runner->assert('validation_failed' === $this->error($runner->call('template_write', ['path' => '../config/'.$name.'.html.twig', 'content' => 'x'])), 'template_write outside of templates/ returns validation_failed');
        $runner->assert('validation_failed' === $this->error($runner->call('template_write', ['path' => $name.'.php', 'content' => 'x'])), 'template_write with another extension returns validation_failed');
        $runner->assert('validation_failed' === $this->error($runner->call('template_write', ['path' => $folder.'/'.$name.'.html5', 'content' => "<?php if ( ?>\n"])), TemplateRepository::supportsPhpTemplates() ? 'template_write refuses a PHP syntax error' : 'template_write refuses PHP templates in Contao 6');

        // Usage check: a content element and another template use the variant
        $page = $f->page(0, 'root', 'Template root', ['dns' => 'mcp-tpl-'.$f->suffix.'.invalid', 'published' => 0]);
        $article = $f->insert('tl_article', ['pid' => $page, 'tstamp' => time(), 'title' => 'Template article', 'inColumn' => 'main']);
        $element = $f->insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'tstamp' => time(), 'type' => 'text', 'customTpl' => $identifier]);

        $f->trackSubtree($page);

        $child = $runner->call('template_write', ['path' => $folder.'/'.$name.'_child.html.twig', 'content' => '{% extends "@Contao/'.$identifier.".html.twig\" %}\n"]);
        $runner->assert(!$child->isError, 'template_write creates a template in a folder');

        $usages = $runner->call('usage_find', ['template' => $identifier]);
        $found = array_map(static fn (array $u): string => (string) ($u['table'] ?? $u['path'] ?? ''), $usages->data['usages'] ?? []);
        $runner->assert(!$usages->isError && \in_array('tl_content', $found, true) && \in_array('templates/'.$folder.'/'.$name.'_child.html.twig', $found, true), 'usage_find finds the custom template of an element and an extending template');

        $renamed = 'content_element/text/'.$name.'_renamed.html.twig';
        $blocked = $runner->call('template_rename', ['path' => $variant, 'new_path' => $renamed]);
        $runner->assert('blocked_by_usage' === $this->error($blocked) && str_contains((string) ($blocked->data['message'] ?? ''), (string) $element) && is_file($this->path($variant)), 'template_rename is refused while a content element uses the template');

        $dry = $runner->call('template_rename', ['path' => $variant, 'new_path' => $renamed, 'dry_run' => true, 'ignore_references' => true]);
        $runner->assert(!$dry->isError && false === ($dry->data['identifier_still_available'] ?? null) && is_file($this->path($variant)), 'template_rename dry run with ignore_references changes nothing');

        $moved = $runner->call('template_rename', ['path' => $folder.'/'.$name.'_child.html.twig', 'new_path' => $folder.'/'.$name.'_moved.html.twig']);
        $runner->assert(!$moved->isError && null !== $this->repository->findByPath('templates/'.$folder.'/'.$name.'_moved.html.twig') && null === $this->repository->findByPath('templates/'.$folder.'/'.$name.'_child.html.twig'), 'template_rename renames an unused template and refreshes the hierarchy');

        if (!TemplateRepository::supportsPhpTemplates()) {
            return;
        }

        $legacy = $runner->call('template_write', ['path' => $folder.'/'.$name.'.html5', 'content' => "<p><?= 'Hello' ?></p>\n"]);
        $moved = $runner->call('template_rename', ['path' => $folder.'/'.$name.'.html5', 'new_path' => $folder.'/'.$name.'_new.html5']);
        $runner->assert(!$legacy->isError && !$moved->isError && is_file($this->path($folder.'/'.$name.'_new.html5')) && null !== $this->repository->findByPath('templates/'.$folder.'/'.$name.'_new.html5'), 'template_rename renames a PHP template');
        $switch = $runner->call('template_rename', ['path' => $folder.'/'.$name.'_new.html5', 'new_path' => $folder.'/'.$name.'_other.html.twig']);
        $runner->assert('validation_failed' === $this->error($switch), 'template_rename does not switch between Twig and PHP');
    }

    private function editors(SmokeRunner $runner, string $folder): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'Template editor root', ['dns' => 'mcp-tpl-ed-'.$f->suffix.'.invalid', 'published' => 0]);

        $legacyEditor = isset($GLOBALS['BE_MOD']['design']['tpl_editor']);

        $editor = $f->editor('templates', $page, $legacyEditor ? ['tpl_editor'] : ['page'], allowedFields: ['tl_templates::name'], cud: ['tl_templates::create', 'tl_templates::update', 'tl_templates::delete']);
        $without = $f->editor('notemplates', $page, ['page']);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $folder, $legacyEditor): void {
                $html5 = $editorRunner->call('template_write', ['path' => $folder.'/editor.html5', 'content' => "<p>Editor</p>\n"]);
                $twig = $editorRunner->call('template_write', ['path' => $folder.'/editor.html.twig', 'content' => "<p>Editor</p>\n"]);

                $runner->assert(\in_array($this->error($html5), ['permission_denied', 'validation_failed'], true) && !is_file($this->path($folder.'/editor.html5')), 'template_write (no administrator) of a PHP template is denied');
                $runner->assert('permission_denied' === $this->error($twig) && !is_file($this->path($folder.'/editor.html.twig')), 'template_write (no administrator) of a Twig template is denied');

                if ($legacyEditor) {
                    $list = $editorRunner->call('template_list', ['source' => 'all', 'filters' => ['type' => 'html5'], 'limit' => 5]);
                    $runner->assert(!$list->isError && \count($list->data['items'] ?? []) > 0, 'template_list (user of the "Templates" module) may read PHP templates');
                }
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('template_list')), 'template_list without template access is denied');
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('template_get', ['identifier' => 'content_element/text'])), 'template_get without template access is denied');
            },
        );
    }

    private function path(string $path): string
    {
        return Path::join($this->projectDir, 'templates', $path);
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
