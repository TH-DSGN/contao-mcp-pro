<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Contao\StringUtil;
use Contao\Validator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Looks up files and folders in the DBAFS (tl_files) by UUID or path and applies
 * the file mounts of the user.
 */
class FileRepository
{
    public const UNTRUSTED_FIELDS = ['name', 'path', 'meta'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly string $uploadPath,
    ) {
    }

    public function uploadPath(): string
    {
        return $this->uploadPath;
    }

    /**
     * Resolves a UUID or a path (relative to the project, e.g. "files/images/a.jpg")
     * to a readable tl_files row.
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function resolve(string $reference): array
    {
        $reference = trim($reference);
        $row = false;

        if (Validator::isStringUuid($reference)) {
            $row = $this->connection->fetchAssociative('SELECT * FROM tl_files WHERE uuid = ?', [StringUtil::uuidToBin($reference)]);
        } elseif (null !== ($path = $this->normalizePath($reference))) {
            $row = $this->connection->fetchAssociative('SELECT * FROM tl_files WHERE path = ?', [$path]);
        }

        if (false === $row || !$this->guard->canAccessPath((string) $row['path'])) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('The file or folder "%s" does not exist or is not visible to you.', $reference), 'Use files_list or files_search to find it; run dbafs_sync if it was uploaded by FTP.');
        }

        return $row;
    }

    /**
     * The result of a file operation: the file as files_list shows it, or only the
     * path in a dry run (nothing was written).
     *
     * @return array<string, mixed>
     */
    public function result(string $path, bool $dryRun): array
    {
        $row = $dryRun ? false : $this->connection->fetchAssociative('SELECT * FROM tl_files WHERE path = ?', [$path]);

        if (false === $row) {
            return ['path' => $path, '_untrusted_fields' => ['path']];
        }

        return [...$this->present($row), '_untrusted_fields' => self::UNTRUSTED_FIELDS];
    }

    /**
     * The path of a folder (UUID or path); the upload folder itself is allowed.
     *
     * @throws ToolException
     */
    public function folderPath(string $reference): string
    {
        if ($this->normalizePath($reference) === $this->uploadPath) {
            if (!$this->guard->canAccessPath($this->uploadPath)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('The folder "%s" is not visible to you.', $this->uploadPath), 'Use files_list to see the folders you can access.');
            }

            return $this->uploadPath;
        }

        $row = $this->resolve($reference);

        if ('folder' !== $row['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is a file, not a folder.', $row['path']));
        }

        return (string) $row['path'];
    }

    /**
     * A path inside the upload folder without "..", or null.
     */
    public function normalizePath(string $path): string|null
    {
        $path = Path::canonicalize(ltrim(str_replace('\\', '/', $path), '/'));

        if ('' === $path || str_starts_with($path, '..') || !Path::isBasePath($this->uploadPath, $path)) {
            return null;
        }

        return $path;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function present(array $row): array
    {
        $item = [
            'uuid' => StringUtil::binToUuid((string) $row['uuid']),
            'path' => (string) $row['path'],
            'name' => (string) $row['name'],
            'type' => (string) $row['type'],
            'updated_at' => RecordPresenter::isoDate($row['tstamp']),
        ];

        if ('file' === $row['type']) {
            $item['extension'] = (string) $row['extension'];
            $item['meta'] = self::meta($row['meta'] ?? null);
        }

        return $item;
    }

    /**
     * Metadata per language: title, alt, link, caption, license.
     *
     * @return array<string, array<string, string>>
     */
    public static function meta(mixed $value): array
    {
        $meta = [];

        foreach (StringUtil::deserialize($value, true) as $language => $fields) {
            if (\is_string($language) && \is_array($fields)) {
                $meta[$language] = array_map(static fn (mixed $v): string => \is_scalar($v) ? (string) $v : '', array_filter($fields, static fn (mixed $v): bool => '' !== $v && null !== $v));
            }
        }

        return $meta;
    }

    /**
     * The folders a non-admin starts from: the file mounts that are not inside
     * another mount.
     *
     * @param list<mixed> $filemounts
     *
     * @return list<array<string, mixed>>
     */
    public function mountRows(array $filemounts): array
    {
        $paths = array_values(array_filter($filemounts, static fn (mixed $p): bool => \is_string($p) && '' !== $p));
        $top = array_filter($paths, static fn (string $p): bool => [] === array_filter($paths, static fn (string $o): bool => $o !== $p && Path::isBasePath($o, $p)));

        if ([] === $top) {
            return [];
        }

        return $this->connection->fetchAllAssociative('SELECT * FROM tl_files WHERE path IN (?) ORDER BY path', [array_values($top)], [ArrayParameterType::STRING]);
    }
}
