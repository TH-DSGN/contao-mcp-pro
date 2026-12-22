<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\Config;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\VirtualFilesystemInterface;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\Dbafs;
use Contao\File;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Usage\Usage;
use ThDsgn\ContaoMcpBundle\Usage\UsageFinder;

/**
 * Writes files and folders like the back end file manager: permissions (file
 * operations and file mounts), upload checks, image size limits and SVG
 * sanitizing. All changes go through Contao's virtual filesystem, which keeps the
 * DBAFS (tl_files) in sync and preserves UUIDs on moves.
 *
 * Paths are relative to the project directory, e.g. "files/images/a.jpg".
 */
class FileWriter
{
    public function __construct(
        private readonly VirtualFilesystemInterface $files,
        private readonly DbafsManager $dbafsManager,
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly ContaoFramework $framework,
        private readonly UploadValidator $validator,
        private readonly LoggerInterface $logger,
        private readonly string $uploadPath,
        private readonly bool $rejectLargeUploads,
        private readonly UsageFinder|null $usageFinder = null,
    ) {
    }

    /**
     * Stores a file in a folder. Images larger than the maximum dimensions are scaled
     * down (or rejected, depending on the configuration), SVGs sanitized.
     *
     * @return array{path: string, size: int, resized: array{0: int, 1: int}|null, sanitized: bool, replaced: bool}
     *
     * @throws ToolException
     */
    public function upload(string $folder, string $name, string $contents, bool $overwrite, ToolContext $context, bool $dryRun): array
    {
        [$path, $extension, $exists] = $this->checkUploadTarget($folder, $name, $overwrite);

        $this->validator->checkSize(\strlen($contents), $this->config('maxFileSize'));
        $this->validator->checkContents($extension, $contents);

        $sanitized = $this->validator->sanitizeSvg($extension, $contents);
        $resize = $this->imageResize($extension, $contents);

        if (!$dryRun) {
            $this->files->write($this->location($path), $sanitized);

            if (null !== $resize) {
                $this->framework->initialize();
                (new File($path))->resizeTo($resize[0], $resize[1]);
            }

            // The DBAFS skips hashing if the modification time did not change (same second).
            // Rehash like the back end, so moves keep recognizing the file.
            if ($exists || null !== $resize) {
                $this->framework->initialize();
                $this->framework->getAdapter(Dbafs::class)->addResource($path);
            }

            $this->log(\sprintf('File "%s" has been uploaded', $path), $context);
        }

        return ['path' => $path, 'size' => \strlen($sanitized), 'resized' => $resize, 'sanitized' => $sanitized !== $contents, 'replaced' => $exists];
    }

    /**
     * Checks permission, folder, file name, file type and an existing file.
     *
     * @return array{0: string, 1: string, 2: bool} path, extension and whether the file exists
     *
     * @throws ToolException
     */
    public function checkUploadTarget(string $folder, string $name, bool $overwrite): array
    {
        $this->deny(ContaoCorePermissions::USER_CAN_UPLOAD_FILES, 'upload files');
        $this->requireFolder($folder);

        $name = $this->validator->fileName($name, $this->sanitizeName($name));
        $extension = strtolower(Path::getExtension($name));
        $path = $folder.'/'.$name;

        $this->requireAccess($path);

        $this->validator->checkType($extension, $this->uploadTypes());

        $exists = $this->files->has($this->location($path));

        if ($exists && $this->files->directoryExists($this->location($path))) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('"%s" is a folder.', $path));
        }

        if ($exists && !$overwrite) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('The file "%s" already exists.', $path), 'Pass "overwrite": true to replace it (the UUID stays the same), or choose another name.');
        }

        return [$path, $extension, $exists];
    }

    /**
     * @throws ToolException
     */
    public function createFolder(string $parent, string $name, ToolContext $context, bool $dryRun): string
    {
        $this->deny(ContaoCorePermissions::USER_CAN_RENAME_FILE, 'create folders');
        $this->requireFolder($parent);

        $path = $parent.'/'.$this->validator->fileName($name, $this->sanitizeName($name));

        $this->requireAccess($path);

        if ($this->files->has($this->location($path))) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('"%s" already exists.', $path));
        }

        if (!$dryRun) {
            // Flysystem creates private folders (0700) by default, which a web server
            // running as another user cannot read. The back end creates them with 0755.
            $this->files->createDirectory($this->location($path), ['visibility' => 'public']);

            $this->log(\sprintf('Folder "%s" has been created', $path), $context);
        }

        return $path;
    }

    /**
     * Moves and/or renames a file or folder. The UUID stays the same, so references
     * by UUID keep working.
     *
     * @throws ToolException
     */
    public function move(string $path, string $targetFolder, string $name, ToolContext $context, bool $dryRun, bool $ignoreReferences = false): string
    {
        $this->deny(ContaoCorePermissions::USER_CAN_RENAME_FILE, 'move or rename files');
        $this->requireAccess($path);
        $this->requireFolder($targetFolder);

        $isFolder = $this->files->directoryExists($this->location($path));
        $name = $this->validator->fileName($name, $this->sanitizeName($name));
        $target = $targetFolder.'/'.$name;

        if ($target === $path) {
            return $path;
        }

        $this->requireAccess($target);

        if ($isFolder && Path::isBasePath($path, $targetFolder)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'A folder cannot be moved into itself or one of its subfolders.');
        }

        // Renaming must not sneak in a forbidden file type
        $extension = strtolower(Path::getExtension($name));

        if (!$isFolder && $extension !== strtolower(Path::getExtension($path))) {
            $this->validator->checkType($extension, $this->uploadTypes());
        }

        // Allow changing only the case of a name on case-insensitive file systems
        if ($this->files->has($this->location($target)) && strtolower($target) !== strtolower($path)) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('"%s" already exists.', $target), 'Choose another name or move the existing item first.');
        }

        // References by UUID follow the file; only paths in texts and files break
        $usages = array_values(array_filter($this->usages($path), static fn (Usage $usage): bool => \in_array($usage->kind, ['file_path', 'file_content'], true)));
        $this->checkUsages(\sprintf('"%s"', $path), $usages, $ignoreReferences, $dryRun, $context, 'moved');

        if (!$dryRun) {
            $this->files->move($this->location($path), $this->location($target));

            $this->log(\sprintf('File or folder "%s" has been moved to "%s"', $path, $target), $context);
        }

        return $target;
    }

    /**
     * Deletes a file or folder permanently (the back end has no undo for files).
     *
     * @return list<string> the deleted paths
     *
     * @throws ToolException
     */
    public function delete(string $path, ToolContext $context, bool $dryRun, bool $ignoreReferences = false): array
    {
        $this->guard->denyUnlessModule('files');

        $this->requireAccess($path);

        if ($path === $this->uploadPath) {
            throw new ToolException(ErrorCode::PermissionDenied, 'The upload folder itself cannot be deleted.');
        }

        $location = $this->location($path);
        $isFolder = $this->files->directoryExists($location);
        $paths = [$path];

        if ($isFolder) {
            foreach ($this->files->listContents($location, true) as $item) {
                $paths[] = $this->uploadPath.'/'.$item->getPath();
            }
        }

        if (\count($paths) > 1) {
            $this->deny(ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY, 'delete folders with their contents');
        } elseif (!$this->guard->isGranted(ContaoCorePermissions::USER_CAN_DELETE_FILE) && !$this->guard->isGranted(ContaoCorePermissions::USER_CAN_DELETE_RECURSIVELY)) {
            throw new ToolException(ErrorCode::PermissionDenied, 'You may not delete files.', 'Ask an administrator for the file operation permission.');
        }

        $this->checkUsages(\sprintf('"%s"', $path), $this->usages($path), $ignoreReferences, $dryRun, $context, 'deleted');

        if (!$dryRun) {
            $isFolder ? $this->files->deleteDirectory($location) : $this->files->delete($location);
            $this->log(\sprintf('File or folder "%s" has been deleted', $path), $context);
        }

        return $paths;
    }

    /**
     * Synchronizes the DBAFS with the file system, e.g. after an FTP upload.
     *
     * @return array{created: list<string>, updated: list<string>, deleted: list<string>}
     *
     * @throws ToolException
     */
    public function sync(string|null $path, ToolContext $context): array
    {
        $this->deny(ContaoCorePermissions::USER_CAN_SYNC_DBAFS, 'synchronize the file system');

        if (null === $path && !$context->user->isAdmin) {
            throw new ToolException(ErrorCode::PermissionDenied, 'Only administrators can synchronize the whole file system.', 'Pass the path of a folder in your file mounts.');
        }

        if (null !== $path) {
            $this->requireAccess($path);
        }

        $changes = null === $path ? $this->dbafsManager->sync() : $this->dbafsManager->sync($path.'/**');

        $this->log(\sprintf('The file system "%s" has been synchronized', $path ?? $this->uploadPath), $context);

        $uploadPath = $this->uploadPath;
        $prefix = static fn (string $p): string => str_starts_with($p, $uploadPath.'/') ? $p : $uploadPath.'/'.$p;

        return [
            'created' => array_map(static fn ($item): string => $prefix($item->getPath()), $changes->getItemsToCreate()),
            'updated' => array_map(static fn ($item): string => $prefix($item->updatesPath() ? $item->getNewPath() : $item->getExistingPath()), $changes->getItemsToUpdate()),
            'deleted' => array_map(static fn ($item): string => $prefix($item->getPath()), $changes->getItemsToDelete()),
        ];
    }

    /**
     * The row of a file or folder in tl_files.
     *
     * @return array<string, mixed>|null
     */
    public function row(string $path): array|null
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_files WHERE path = ?', [$path]);

        return false === $row ? null : $row;
    }

    /**
     * @throws ToolException
     */
    private function requireFolder(string $path): void
    {
        $this->requireAccess($path);

        if ($path !== $this->uploadPath && !$this->files->directoryExists($this->location($path))) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('The folder "%s" does not exist or is not visible to you.', $path), 'Use files_list to find the folder, or create it with folder_create.');
        }
    }

    /**
     * @throws ToolException
     */
    private function requireAccess(string $path): void
    {
        if ($path !== $this->uploadPath && !Path::isBasePath($this->uploadPath, $path)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is outside the upload folder "%s".', $path, $this->uploadPath));
        }

        if (!$this->guard->canAccessPath($path)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('"%s" does not exist or is not visible to you.', $path), 'Use files_list to see the folders you can access.');
        }
    }

    /**
     * @throws ToolException
     */
    private function deny(string $permission, string $what): void
    {
        $this->guard->denyUnlessModule('files');

        if (!$this->guard->isGranted($permission)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You may not %s.', $what), 'Ask an administrator for the file operation permission in your user group.');
        }
    }

    private function location(string $path): string
    {
        return Path::makeRelative($path, $this->uploadPath);
    }

    private function sanitizeName(string $name): string
    {
        $this->framework->initialize();

        return trim($this->framework->getAdapter(StringUtil::class)->sanitizeFileName(trim($name)));
    }

    /**
     * @return list<string>
     */
    private function uploadTypes(): array
    {
        $types = $this->framework->getAdapter(Config::class)->get('uploadTypes');

        return array_values(array_filter(array_map('trim', explode(',', strtolower(\is_string($types) ? $types : '')))));
    }

    private function config(string $key): int
    {
        $this->framework->initialize();

        $value = $this->framework->getAdapter(Config::class)->get($key);

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return array{0: int, 1: int}|null
     *
     * @throws ToolException
     */
    private function imageResize(string $extension, string $contents): array|null
    {
        if (!\in_array($extension, UploadValidator::IMAGE_TYPES, true)) {
            return null;
        }

        $size = @getimagesizefromstring($contents);

        if (false === $size) {
            // AVIF, HEIC or JXL may not be supported by GD; the back end skips them too
            return null;
        }

        $maxWidth = $this->config('imageWidth');
        $maxHeight = $this->config('imageHeight');
        $target = $this->validator->scaledSize($size[0], $size[1], $maxWidth, $maxHeight);

        if (null !== $target && $this->rejectLargeUploads) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The image is larger than %dx%d pixels.', $maxWidth, $maxHeight), 'Scale the image down before uploading.');
        }

        return $target;
    }

    /**
     * Usages of a file or folder and everything inside it. Its own contents are
     * not searched.
     *
     * @return list<Usage>
     */
    public function usages(string $path): array
    {
        if (null === $this->usageFinder) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative("SELECT uuid, path FROM tl_files WHERE path = ? OR path LIKE ? ESCAPE '!'", [$path, str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $path).'/%']);
        $files = array_map(static fn (array $row): array => ['uuid' => (string) $row['uuid'], 'path' => (string) $row['path']], $rows);

        if ([] === $files) {
            $files = [['uuid' => '', 'path' => $path]];
        }

        return $this->usageFinder->findFiles($files, [$path]);
    }

    /**
     * @param list<Usage> $usages
     *
     * @throws ToolException
     */
    private function checkUsages(string $subject, array $usages, bool $ignoreReferences, bool $dryRun, ToolContext $context, string $action): void
    {
        if ([] === $usages) {
            return;
        }

        if (!$ignoreReferences) {
            throw RecordWriter::blockedByUsage($subject, $usages);
        }

        if (!$dryRun) {
            $this->log(\sprintf('%s was %s with ignore_references although %d references point to it', $subject, $action, \count($usages)), $context);
        }
    }

    private function log(string $message, ToolContext $context): void
    {
        $this->logger->info($message.' (via MCP)', ['contao' => new ContaoContext(__METHOD__, ContaoContext::FILES, (string) $context->user->username, null, null, 'BE')]);
    }
}
