<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Writing files: upload checks, folders, move, rename, metadata, delete and DBAFS
 * sync, as administrator and as an editor with a file mount.
 */
final class FileWriteSmokeSection implements SmokeSectionInterface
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
        return 'file write tools';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $this->framework->initialize();

        $base = $this->uploadPath.'/mcp-write-'.$f->suffix;

        $config = $this->framework->getAdapter(Config::class);
        $imageWidth = $config->get('imageWidth');

        try {
            $folder = $runner->call('folder_create', ['name' => 'mcp-write-'.$f->suffix]);

            $runner->assert(!$folder->isError && $base === ($folder->data['path'] ?? null) && isset($folder->data['uuid']), 'folder_create creates a folder with UUID');
            $runner->assert($this->hasDefaultMode(Path::join($this->projectDir, $base), 0o755), 'folder_create creates a folder the web server can read');
            $runner->call('folder_create', ['parent' => $base, 'name' => 'mounted']);
            $runner->call('folder_create', ['parent' => $base, 'name' => 'foreign']);

            $this->uploads($runner, $base, $config);
            $this->changes($runner, $base);
            $this->editor($runner, $base);
        } finally {
            $config->set('imageWidth', $imageWidth);

            foreach ($this->connection->fetchFirstColumn('SELECT path FROM tl_files WHERE path LIKE ? ORDER BY LENGTH(path) DESC', [$base.'%']) as $path) {
                $this->connection->delete('tl_files', ['path' => $path]);
            }

            (new Filesystem())->remove(Path::join($this->projectDir, $base));
            $f->cleanup();
        }
    }

    private function uploads(SmokeRunner $runner, string $base, mixed $config): void
    {
        $png = $this->png(40, 30);

        $dry = $runner->call('file_upload', ['folder' => $base, 'name' => 'dry.png', 'content_base64' => base64_encode($png), 'dry_run' => true]);
        $runner->assert(!$dry->isError && !is_file(Path::join($this->projectDir, $base, 'dry.png')), 'file_upload dry run writes nothing');

        $upload = $runner->call('file_upload', ['folder' => $base, 'name' => 'photo.png', 'content_base64' => base64_encode($png)]);
        $uuid = $upload->data['uuid'] ?? null;

        $runner->assert(!$upload->isError && \is_string($uuid) && is_file(Path::join($this->projectDir, $base, 'photo.png')), 'file_upload stores the file in the DBAFS');
        $runner->assert($this->hasDefaultMode(Path::join($this->projectDir, $base, 'photo.png'), 0o666), 'file_upload stores a file the web server can read');

        $runner->assert('conflict' === $this->error($runner->call('file_upload', ['folder' => $base, 'name' => 'photo.png', 'content_base64' => base64_encode($png)])), 'file_upload does not overwrite without "overwrite"');

        $replaced = $runner->call('file_upload', ['folder' => $base, 'name' => 'photo.png', 'content_base64' => base64_encode($this->png(20, 20)), 'overwrite' => true]);

        $runner->assert(!$replaced->isError && true === ($replaced->data['replaced'] ?? null) && $uuid === ($replaced->data['uuid'] ?? null), 'file_upload with "overwrite" keeps the UUID');

        $runner->assert('validation_failed' === $this->error($runner->call('file_upload', ['folder' => $base, 'name' => 'script.php', 'content_base64' => base64_encode('<?php echo 1;')])), 'file_upload rejects file types that are not allowed');
        $runner->assert('validation_failed' === $this->error($runner->call('file_upload', ['folder' => $base, 'name' => 'fake.jpg', 'content_base64' => base64_encode('not an image')])), 'file_upload rejects contents that do not match the extension');
        $runner->assert('validation_failed' === $this->error($runner->call('file_upload', ['folder' => $base, 'url' => 'https://127.0.0.1/image.png'])), 'file_upload by URL rejects private addresses');

        $svg = $runner->call('file_upload', ['folder' => $base, 'name' => 'logo.svg', 'content_base64' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect width="1" height="1" onclick="alert(2)"/></svg>')]);
        $stored = (string) @file_get_contents(Path::join($this->projectDir, $base, 'logo.svg'));
        $runner->assert(!$svg->isError && true === ($svg->data['sanitized'] ?? null) && !str_contains($stored, 'script') && !str_contains($stored, 'onclick') && str_contains($stored, '<rect'), 'file_upload removes scripts from SVG images');

        // Upload in parts
        $first = $runner->call('file_upload', ['folder' => $base, 'name' => 'parts.png', 'content_base64' => base64_encode(substr($png, 0, 40)), 'final' => false]);
        $uploadId = (string) ($first->data['upload_id'] ?? '');
        $last = $runner->call('file_upload', ['upload_id' => $uploadId, 'content_base64' => base64_encode(substr($png, 40))]);

        $runner->assert(!$first->isError && !$last->isError && $png === @file_get_contents(Path::join($this->projectDir, $base, 'parts.png')), 'file_upload assembles a file sent in parts');
        $runner->assert('not_found' === $this->error($runner->call('file_upload', ['upload_id' => $uploadId, 'content_base64' => base64_encode('x')])), 'a finished upload in parts cannot be continued');

        // Large images are scaled down like in the back end
        $config->set('imageWidth', 100);
        $large = $runner->call('file_upload', ['folder' => $base, 'name' => 'large.png', 'content_base64' => base64_encode($this->png(300, 90))]);
        $size = @getimagesize(Path::join($this->projectDir, $base, 'large.png'));
        $runner->assert(!$large->isError && ['width' => 100, 'height' => 30] === ($large->data['resized_to'] ?? null) && false !== $size && 100 === $size[0], 'file_upload scales down images larger than the maximum width');
    }

    private function changes(SmokeRunner $runner, string $base): void
    {
        $uuid = StringUtil::binToUuid((string) $this->connection->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', [$base.'/photo.png']));

        $renamed = $runner->call('file_rename', ['file' => $uuid, 'new_name' => 'team.png']);

        $runner->assert(!$renamed->isError && $base.'/team.png' === ($renamed->data['path'] ?? null) && $uuid === ($renamed->data['uuid'] ?? null), 'file_rename keeps the UUID');
        $runner->assert('validation_failed' === $this->error($runner->call('file_rename', ['file' => $uuid, 'new_name' => 'team.php'])), 'file_rename rejects a forbidden extension');

        $moved = $runner->call('file_move', ['file' => $uuid, 'target_folder' => $base.'/mounted']);

        $runner->assert(!$moved->isError && $base.'/mounted/team.png' === ($moved->data['path'] ?? null) && $uuid === ($moved->data['uuid'] ?? null), 'file_move keeps the UUID');
        $runner->assert('validation_failed' === $this->error($runner->call('file_move', ['file' => $base, 'target_folder' => $base.'/mounted'])), 'file_move into the own subfolder is rejected');

        $meta = $runner->call('file_meta_update', ['file' => $uuid, 'meta' => ['en' => ['alt' => 'Our team', 'caption' => 'Summer 2026']]]);
        $read = $runner->call('file_get', ['file' => $uuid]);

        $runner->assert(!$meta->isError && 'Our team' === ($read->data['meta']['en']['alt'] ?? null), 'file_meta_update stores the metadata');
        $runner->assert((int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_version WHERE fromTable = 'tl_files' AND pid = ?", [(int) ($meta->data['id'] ?? 0)]) >= 1, 'file_meta_update creates a version');

        $part = $runner->call('file_important_part', ['file' => $uuid, 'x' => 0.25, 'y' => 0, 'width' => 0.5, 'height' => 1]);
        $runner->assert(!$part->isError && 0.25 === (float) $this->connection->fetchOne('SELECT importantPartX FROM tl_files WHERE path = ?', [$base.'/mounted/team.png']), 'file_important_part stores the important part');

        // Files copied by FTP appear after a sync
        (new Filesystem())->dumpFile(Path::join($this->projectDir, $base, 'foreign/ftp.txt'), 'uploaded by FTP');
        $sync = $runner->call('dbafs_sync', ['path' => $base]);
        $runner->assert(!$sync->isError && \in_array($base.'/foreign/ftp.txt', $sync->data['created'] ?? [], true), 'dbafs_sync adds files copied by FTP');

        $dry = $runner->call('file_delete', ['file' => $base.'/foreign', 'dry_run' => true]);
        $runner->assert(!$dry->isError && 2 === ($dry->data['deleted_count'] ?? null) && is_file(Path::join($this->projectDir, $base, 'foreign/ftp.txt')), 'file_delete dry run lists the folder contents without deleting');

        $deleted = $runner->call('file_delete', ['file' => $base.'/logo.svg']);
        $runner->assert(!$deleted->isError && false === $this->connection->fetchOne('SELECT id FROM tl_files WHERE path = ?', [$base.'/logo.svg']), 'file_delete removes the file and its DBAFS entry');
    }

    private function editor(SmokeRunner $runner, string $base): void
    {
        $f = $this->fixtures;
        $mountUuid = (string) $this->connection->fetchOne('SELECT uuid FROM tl_files WHERE path = ?', [$base.'/mounted']);

        $page = $f->page(0, 'root', 'File editor root', ['dns' => 'mcp-files-'.$f->suffix.'.invalid', 'published' => 0]);
        $editor = $f->editor('filewriter', $page, ['files'], fileMounts: [$mountUuid], allowedFields: ['tl_files::meta']);
        $noFiles = $f->editor('nofiles', $page, ['page'], fileMounts: [$mountUuid]);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $noFilesRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($noFiles, 'smoke_test'));
        $png = base64_encode($this->png(10, 10));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $base, $png): void {
                $runner->assert(!$editorRunner->call('file_upload', ['folder' => $base.'/mounted', 'name' => 'editor.png', 'content_base64' => $png])->isError, 'file_upload (editor) works in the file mount');
                $runner->assert('not_found' === $this->error($editorRunner->call('file_upload', ['folder' => $base.'/foreign', 'name' => 'editor.png', 'content_base64' => $png])), 'file_upload (editor) outside the file mount returns not_found');
                $runner->assert('not_found' === $this->error($editorRunner->call('file_move', ['file' => $base.'/mounted/editor.png', 'target_folder' => $base.'/foreign'])), 'file_move (editor) out of the file mount returns not_found');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('dbafs_sync', ['path' => $base.'/mounted'])), 'dbafs_sync (editor) without the sync permission is denied');
                $runner->assert(!$editorRunner->call('file_meta_update', ['file' => $base.'/mounted/editor.png', 'meta' => ['en' => ['alt' => 'Editor image']]])->isError, 'file_meta_update (editor) works in the file mount');
                $runner->assert('not_found' === $this->error($editorRunner->call('file_meta_update', ['file' => $base.'/large.png', 'meta' => ['en' => ['alt' => 'x']]])), 'file_meta_update (editor) outside the file mount returns not_found');
            },
        );

        $this->securityContext->runAs(
            $noFiles,
            function () use ($runner, $noFilesRunner, $base, $png): void {
                $runner->assert('permission_denied' === $this->error($noFilesRunner->call('file_upload', ['folder' => $base.'/mounted', 'name' => 'x.png', 'content_base64' => $png])), 'file_upload without the files module is denied');
            },
        );
    }

    /**
     * Whether a path has the given permissions, reduced by the umask of the process.
     */
    private function hasDefaultMode(string $path, int $mode): bool
    {
        $expected = $mode & ~umask();
        $actual = fileperms($path) & 0o777;

        return $expected === $actual;
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 80, 40));

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
