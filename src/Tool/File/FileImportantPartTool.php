<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;
use ThDsgn\ContaoMcpBundle\Writer\UploadValidator;

final class FileImportantPartTool implements ToolInterface
{
    public function __construct(
        private readonly FileRepository $repository,
        private readonly RecordWriter $writer,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'file_important_part';
    }

    public function getDescription(): string
    {
        return 'Sets the important part of an image (e.g. a face), which Contao keeps visible when it crops the image for different sizes. Values are fractions of the image size from 0 to 1, measured from the top left corner; "reset": true removes it.';
    }

    public function getInputSchema(): array
    {
        $fraction = ['type' => 'number', 'minimum' => 0, 'maximum' => 1];

        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'description' => 'UUID or path of the image.'],
                'x' => [...$fraction, 'description' => 'Left edge (0 = left, 1 = right).'],
                'y' => [...$fraction, 'description' => 'Top edge (0 = top, 1 = bottom).'],
                'width' => $fraction,
                'height' => $fraction,
                'reset' => ['type' => 'boolean', 'default' => false],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['file'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Set important part of image', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $row = FileRecord::editable($this->repository, $this->guard, (string) ($arguments['file'] ?? ''));

        if ('file' !== $row['type'] || !\in_array(strtolower((string) $row['extension']), [...UploadValidator::IMAGE_TYPES, 'svg', 'svgz'], true)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Only images have an important part.');
        }

        if ($arguments['reset'] ?? false) {
            $part = ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0];
        } else {
            $part = [];

            foreach (['x', 'y', 'width', 'height'] as $key) {
                $value = $arguments[$key] ?? null;

                if (!is_numeric($value) || $value < 0 || $value > 1) {
                    throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" must be a number from 0 to 1.', $key), 'Pass x, y, width and height as fractions of the image size, or "reset": true.');
                }

                $part[$key] = (float) $value;
            }

            if ($part['width'] <= 0 || $part['height'] <= 0 || $part['x'] + $part['width'] > 1.0001 || $part['y'] + $part['height'] > 1.0001) {
                throw new ToolException(ErrorCode::ValidationFailed, 'The important part must lie inside the image and must not be empty.');
            }
        }

        $values = [
            'importantPartX' => (string) $part['x'],
            'importantPartY' => (string) $part['y'],
            'importantPartWidth' => (string) $part['width'],
            'importantPartHeight' => (string) $part['height'],
        ];

        $result = $this->writer->update('tl_files', (int) $row['id'], $values, $context, (bool) ($arguments['dry_run'] ?? false));

        return [...WriteSchema::response($result), 'path' => (string) $row['path']];
    }
}
