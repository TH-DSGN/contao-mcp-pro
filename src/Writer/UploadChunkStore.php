<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Symfony\Component\Filesystem\Filesystem;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Collects the parts of a file that is uploaded in several tool calls. Parts are
 * stored under var/mcp/uploads, bound to the user and removed after an hour.
 */
class UploadChunkStore
{
    public const TTL = 3600;

    private readonly string $directory;

    private readonly Filesystem $filesystem;

    public function __construct(string $projectDir)
    {
        $this->directory = $projectDir.'/var/mcp/uploads';
        $this->filesystem = new Filesystem();
    }

    /**
     * Starts an upload and returns its ID.
     *
     * @param array<string, mixed> $target folder, name and overwrite flag
     */
    public function start(int $userId, array $target, string $data): string
    {
        $this->purge();

        $id = bin2hex(random_bytes(16));

        $this->filesystem->mkdir($this->directory, 0o700);
        $this->filesystem->dumpFile($this->path($id, 'json'), json_encode(['user' => $userId, 'target' => $target, 'created' => time()], JSON_THROW_ON_ERROR));
        $this->filesystem->dumpFile($this->path($id, 'part'), $data);

        return $id;
    }

    /**
     * Appends a part and returns the total size so far. Without a maximum size
     * (Contao setting 0) uploads are unlimited, like in the back end; abandoned parts
     * are removed after one hour.
     *
     * @throws ToolException
     */
    public function append(string $id, int $userId, string $data, int $maxSize): int
    {
        $this->state($id, $userId);

        $size = (int) filesize($this->path($id, 'part')) + \strlen($data);

        if ($maxSize > 0 && $size > $maxSize) {
            $this->remove($id);

            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The file is too large (more than %d bytes); the upload was cancelled.', $maxSize));
        }

        $this->filesystem->appendToFile($this->path($id, 'part'), $data);

        return $size;
    }

    /**
     * @return array<string, mixed> the target of the upload
     *
     * @throws ToolException
     */
    public function target(string $id, int $userId): array
    {
        $target = $this->state($id, $userId)['target'] ?? null;

        return \is_array($target) ? $target : [];
    }

    /**
     * @throws ToolException
     */
    public function contents(string $id, int $userId): string
    {
        $this->state($id, $userId);

        return (string) file_get_contents($this->path($id, 'part'));
    }

    public function remove(string $id): void
    {
        if (1 === preg_match('/^[0-9a-f]{32}$/', $id)) {
            $this->filesystem->remove([$this->path($id, 'json'), $this->path($id, 'part')]);
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    private function state(string $id, int $userId): array
    {
        $state = null;

        if (1 === preg_match('/^[0-9a-f]{32}$/', $id) && is_file($this->path($id, 'json')) && is_file($this->path($id, 'part'))) {
            $state = json_decode((string) file_get_contents($this->path($id, 'json')), true);
        }

        if (!\is_array($state) || ($state['user'] ?? null) !== $userId || (int) ($state['created'] ?? 0) < time() - self::TTL) {
            throw new ToolException(ErrorCode::NotFound, 'The upload does not exist or has expired.', 'Start the upload again without "upload_id"; uploads expire after one hour.');
        }

        return $state;
    }

    private function purge(): void
    {
        foreach (glob($this->directory.'/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - self::TTL) {
                $this->remove(basename($file, '.json'));
            }
        }
    }

    private function path(string $id, string $suffix): string
    {
        return $this->directory.'/'.$id.'.'.$suffix;
    }
}
