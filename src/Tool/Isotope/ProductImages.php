<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Contao\StringUtil;
use Contao\Validator;
use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Isotope keeps product images in its own folder (isotope/<first letter>/<name>)
 * outside the file manager. Images are copied there from files/ before the
 * product is saved, and removed again if nothing was saved.
 */
class ProductImages
{
    private const KEYS = ['src', 'alt', 'desc', 'link', 'translate'];

    /**
     * @param list<string> $imageExtensions
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly string $projectDir,
        private readonly string $uploadPath,
        private readonly array $imageExtensions,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    /**
     * Runs $write with the image names of the shop in $fields.
     *
     * @template T
     *
     * @param array<string, mixed>              $fields
     * @param list<string>                      $current names of the images the product already has
     * @param \Closure(array<string, mixed>): T $write
     *
     * @return T
     *
     * @throws ToolException
     */
    public function with(array $fields, array $current, bool $dryRun, \Closure $write): mixed
    {
        if (!isset($fields['images'])) {
            return $write($fields);
        }

        $copied = [];
        $saved = false;

        try {
            $fields['images'] = $this->copy($fields['images'], $current, $copied);
            $result = $write($fields);
            $saved = !$dryRun;

            return $result;
        } finally {
            if (!$saved) {
                $this->filesystem->remove($copied);
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function names(mixed $images): array
    {
        $names = [];

        foreach (StringUtil::deserialize($images, true) as $image) {
            if (\is_array($image) && \is_string($image['src'] ?? null)) {
                $names[] = $image['src'];
            }
        }

        return $names;
    }

    /**
     * @param list<string> $current
     * @param list<string> $copied  receives the new files
     *
     * @return list<array<string, string>>
     *
     * @throws ToolException
     */
    private function copy(mixed $images, array $current, array &$copied): array
    {
        if (!\is_array($images) || !array_is_list($images)) {
            throw new ToolException(ErrorCode::ValidationFailed, '"images" expects a list.', 'Example: ["files/shop/shirt.jpg", {"src": "files/shop/back.jpg", "alt": "Back"}].');
        }

        $result = [];

        foreach ($images as $image) {
            $image = \is_array($image) ? $image : ['src' => $image];
            $src = $image['src'] ?? null;

            if (!\is_string($src) || '' === $src || [] !== array_diff(array_keys($image), self::KEYS) || [] !== array_filter($image, static fn (mixed $value): bool => null !== $value && !\is_scalar($value))) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Each image needs "src" and may have "alt", "desc" and "link".', 'Example: {"src": "files/shop/shirt.jpg", "alt": "Shirt"}.');
            }

            $image['src'] = \in_array($src, $current, true) ? $src : $this->import($src, $copied);

            $result[] = array_map('strval', ['alt' => '', 'desc' => '', 'link' => '', 'translate' => 'none', ...$image]);
        }

        return $result;
    }

    /**
     * @param list<string> $copied
     *
     * @throws ToolException
     */
    private function import(string $src, array &$copied): string
    {
        $uuid = Validator::isStringUuid($src);

        $path = $this->connection->fetchOne(
            \sprintf("SELECT path FROM tl_files WHERE type = 'file' AND %s = ?", $uuid ? 'uuid' : 'path'),
            [$uuid ? StringUtil::uuidToBin($src) : $src],
        );

        if (!\is_string($path) || !str_starts_with($path, $this->uploadPath.'/') || !$this->guard->canAccessPath($path) || !is_file($this->projectDir.'/'.$path)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('The image "%s" does not exist or is not visible to you.', $src), 'Upload it with file_upload or find it with files_search.');
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (!\in_array($extension, $this->imageExtensions, true)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not an image.', $path), 'Allowed: '.implode(', ', $this->imageExtensions).'.');
        }

        $source = $this->projectDir.'/'.$path;
        $base = StringUtil::standardize(pathinfo($path, PATHINFO_FILENAME)) ?: 'image';
        $target = $this->target($base.'.'.$extension);
        $hash = (string) hash_file('xxh3', $source);

        // Same rule as Isotope: another file with this name gets the hash appended
        if (is_file($target) && hash_file('xxh3', $target) !== $hash) {
            $target = $this->target($base.'-'.$hash.'.'.$extension);
        }

        if (!is_file($target)) {
            $this->filesystem->mkdir(\dirname($target));
            $this->filesystem->copy($source, $target);

            $copied[] = $target;
        }

        return basename($target);
    }

    private function target(string $name): string
    {
        return $this->projectDir.'/isotope/'.$name[0].'/'.$name;
    }
}
