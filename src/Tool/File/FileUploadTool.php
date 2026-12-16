<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\FileWriter;
use ThDsgn\ContaoMcpBundle\Writer\UploadChunkStore;
use ThDsgn\ContaoMcpBundle\Writer\UrlDownloader;

final class FileUploadTool implements ToolInterface
{
    /**
     * Largest part per call (decoded).
     */
    public const MAX_CHUNK_BYTES = 4 * 1024 * 1024;

    public function __construct(
        private readonly FileRepository $repository,
        private readonly FileWriter $writer,
        private readonly UploadChunkStore $chunks,
        private readonly UrlDownloader $downloader,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function getName(): string
    {
        return 'file_upload';
    }

    public function getDescription(): string
    {
        return 'Uploads a file into a folder of the file manager, from base64 data or a public HTTPS URL. The same checks as in the back end apply: allowed file types and size, matching contents, SVGs are cleaned, large images are scaled down. Larger files can be sent in parts: send the first part with "final": false, then the next parts with the returned "upload_id" (max. 4 MB per part). Find the folder with files_list; use the returned UUID in content elements (e.g. singleSRC) and add metadata with file_meta_update.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'folder' => ['type' => 'string', 'description' => 'UUID or path of the target folder, e.g. "files/images" (not needed with upload_id).'],
                'name' => ['type' => 'string', 'maxLength' => 255, 'description' => 'File name with extension; with "url" the name from the URL is used if omitted.'],
                'content_base64' => ['type' => 'string', 'description' => 'File contents (or the current part) as base64.'],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Public HTTPS URL to download the file from (instead of content_base64).'],
                'upload_id' => ['type' => 'string', 'description' => 'ID of an upload in parts, returned by the first call.'],
                'final' => ['type' => 'boolean', 'default' => true, 'description' => 'false if more parts follow.'],
                'overwrite' => ['type' => 'boolean', 'default' => false, 'description' => 'Replace an existing file with the same name (the UUID stays the same).'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Upload file', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: true);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $userId = (int) $context->user->id;
        $final = (bool) ($arguments['final'] ?? true);
        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $uploadId = isset($arguments['upload_id']) ? (string) $arguments['upload_id'] : null;

        if (null !== $uploadId) {
            $size = $this->chunks->append($uploadId, $userId, $this->decode($arguments), $this->maxFileSize());

            if (!$final) {
                return ['upload_id' => $uploadId, 'received_bytes' => $size, 'final' => false];
            }

            $target = $this->chunks->target($uploadId, $userId);
            $contents = $this->chunks->contents($uploadId, $userId);

            try {
                return $this->store((string) ($target['folder'] ?? ''), (string) ($target['name'] ?? ''), $contents, (bool) ($target['overwrite'] ?? false), $context, $dryRun);
            } finally {
                if (!$dryRun) {
                    $this->chunks->remove($uploadId);
                }
            }
        }

        $folder = $this->repository->folderPath((string) ($arguments['folder'] ?? ''));
        $name = trim((string) ($arguments['name'] ?? ''));
        $overwrite = (bool) ($arguments['overwrite'] ?? false);

        if (isset($arguments['url'])) {
            if (isset($arguments['content_base64'])) {
                throw new ToolException(ErrorCode::ValidationFailed, 'Pass either "url" or "content_base64", not both.');
            }

            $download = $this->downloader->download((string) $arguments['url'], $this->maxFileSize());

            return $this->store($folder, '' !== $name ? $name : $download['name'], $download['contents'], $overwrite, $context, $dryRun);
        }

        if ('' === $name) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the file name in "name".');
        }

        $data = $this->decode($arguments);

        if (!$final) {
            // Check the target before receiving more parts
            $this->writer->checkUploadTarget($folder, $name, $overwrite);

            $id = $this->chunks->start($userId, ['folder' => $folder, 'name' => $name, 'overwrite' => $overwrite], $data);

            return ['upload_id' => $id, 'received_bytes' => \strlen($data), 'final' => false];
        }

        return $this->store($folder, $name, $data, $overwrite, $context, $dryRun);
    }

    /**
     * @return array<string, mixed>
     */
    private function store(string $folder, string $name, string $contents, bool $overwrite, ToolContext $context, bool $dryRun): array
    {
        $result = $this->writer->upload($folder, $name, $contents, $overwrite, $context, $dryRun);

        return [
            ...$this->repository->result($result['path'], $dryRun),
            'size' => $result['size'],
            'replaced' => $result['replaced'],
            'sanitized' => $result['sanitized'],
            'resized_to' => null === $result['resized'] ? null : ['width' => $result['resized'][0], 'height' => $result['resized'][1]],
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws ToolException
     */
    private function decode(array $arguments): string
    {
        $encoded = $arguments['content_base64'] ?? null;

        if (!\is_string($encoded) || '' === $encoded) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the file contents as base64 in "content_base64" (or a "url").');
        }

        if (\strlen($encoded) > (int) ceil(self::MAX_CHUNK_BYTES / 3) * 4 + 4) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The part is too large (max. 4 MB).', 'Send the file in several parts with "final": false and "upload_id".');
        }

        $data = base64_decode(preg_replace('/\s+/', '', $encoded) ?? '', true);

        if (false === $data || '' === $data) {
            throw new ToolException(ErrorCode::ValidationFailed, '"content_base64" is not valid base64.');
        }

        return $data;
    }

    private function maxFileSize(): int
    {
        $this->framework->initialize();
        $value = $this->framework->getAdapter(Config::class)->get('maxFileSize');

        return is_numeric($value) ? (int) $value : 0;
    }
}
