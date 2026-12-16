<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use Symfony\Component\Filesystem\Path;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class FileGetTool implements ToolInterface
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff'];

    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly FileRepository $files,
        private readonly string $projectDir,
    ) {
    }

    public function getName(): string
    {
        return 'file_get';
    }

    public function getDescription(): string
    {
        return 'Returns the details of one file or folder by UUID or path: size, MIME type, image dimensions, important part (focus area for cropping) and metadata per language (title, alt text, link, caption). Find files with files_list or files_search.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'maxLength' => 1024, 'description' => 'UUID or path, e.g. "files/images/team.jpg".'],
            ],
            'required' => ['file'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get file', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->denyUnlessModule('files');

        $row = $this->files->resolve((string) ($arguments['file'] ?? ''));
        $item = $this->files->present($row);

        $absolute = Path::join($this->projectDir, (string) $row['path']);

        $item['exists'] = file_exists($absolute);
        $item['protected'] = (bool) ($row['protected'] ?? false);

        if ('file' === $row['type']) {
            $item['size'] = $item['exists'] ? (filesize($absolute) ?: 0) : null;
            $item['mime_type'] = $item['exists'] ? (mime_content_type($absolute) ?: null) : null;
            $item['hash'] = (string) $row['hash'];

            if ($item['exists'] && \in_array(strtolower((string) $row['extension']), self::IMAGE_EXTENSIONS, true)) {
                $size = @getimagesize($absolute);

                $item['width'] = false !== $size ? $size[0] : null;
                $item['height'] = false !== $size ? $size[1] : null;

                $item['important_part'] = [
                    'x' => (float) ($row['importantPartX'] ?? 0),
                    'y' => (float) ($row['importantPartY'] ?? 0),
                    'width' => (float) ($row['importantPartWidth'] ?? 0),
                    'height' => (float) ($row['importantPartHeight'] ?? 0),
                ];
            }
        }

        return [...$item, '_untrusted_fields' => FileRepository::UNTRUSTED_FIELDS];
    }
}
