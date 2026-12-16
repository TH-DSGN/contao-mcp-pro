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

final class FileMetaUpdateTool implements ToolInterface
{
    public const META_FIELDS = ['title', 'alt', 'link', 'caption', 'license'];

    public function __construct(
        private readonly FileRepository $repository,
        private readonly RecordWriter $writer,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'file_meta_update';
    }

    public function getDescription(): string
    {
        return 'Sets the metadata of a file per language: title, alt text, link, caption and license. Only the passed fields change; an empty string removes a value, null removes the whole language. Alt texts matter for accessibility and SEO. Read the current values with file_get.';
    }

    public function getInputSchema(): array
    {
        $fields = [];

        foreach (self::META_FIELDS as $field) {
            $fields[$field] = ['type' => 'string'];
        }

        return [
            'type' => 'object',
            'properties' => [
                'file' => ['type' => 'string', 'description' => 'UUID or path of the file.'],
                'meta' => [
                    'type' => 'object',
                    'description' => 'Metadata per language code, e.g. {"de": {"alt": "Team photo", "caption": "Our team"}}.',
                    'additionalProperties' => [
                        'oneOf' => [
                            ['type' => 'object', 'properties' => $fields, 'additionalProperties' => false],
                            ['type' => 'null'],
                        ],
                    ],
                ],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['file', 'meta'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Update file metadata', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $row = FileRecord::editable($this->repository, $this->guard, (string) ($arguments['file'] ?? ''));

        if ('file' !== $row['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Folders have no metadata.');
        }

        $input = $arguments['meta'] ?? null;

        if (!\is_array($input) || [] === $input || array_is_list($input)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the metadata per language in "meta".', 'Example: {"meta": {"de": {"alt": "Team photo"}}}.');
        }

        $meta = FileRepository::meta($row['meta'] ?? null);

        foreach ($input as $language => $fields) {
            if (1 !== preg_match('/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', (string) $language)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a language code.', $language), 'Use a code like "de", "en" or "de_CH".');
            }

            if (null === $fields) {
                unset($meta[$language]);

                continue;
            }

            if (!\is_array($fields) || [] !== array_diff(array_keys($fields), self::META_FIELDS)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Invalid metadata for "%s".', $language), 'Allowed fields: '.implode(', ', self::META_FIELDS).'.');
            }

            foreach ($fields as $field => $value) {
                $meta[$language][$field] = \is_scalar($value) ? (string) $value : '';
            }
        }

        // Every language keeps all fields, like the back end stores them
        $stored = [];

        foreach ($meta as $language => $fields) {
            $fields = array_filter($fields, static fn (string $v): bool => '' !== $v);

            if ([] !== $fields) {
                $stored[$language] = array_merge(array_fill_keys(self::META_FIELDS, ''), $fields);
            }
        }

        $result = $this->writer->update('tl_files', (int) $row['id'], ['meta' => $stored], $context, (bool) ($arguments['dry_run'] ?? false));

        return [...WriteSchema::response($result), 'path' => (string) $row['path']];
    }
}
