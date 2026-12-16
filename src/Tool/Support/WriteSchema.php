<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

/**
 * Shared input schema parts and the response format of the write tools.
 */
final class WriteSchema
{
    public const IGNORE_REFERENCES = ['type' => 'boolean', 'default' => false, 'description' => 'Go ahead even if other records, insert tags or files still point to it (they break). Only when the user explicitly confirmed this after you named the usages. Logged.'];

    public const DRY_RUN = ['type' => 'boolean', 'default' => false, 'description' => 'Validate and return the planned changes without saving anything.'];

    /**
     * @return array<string, mixed>
     */
    public static function position(string $what): array
    {
        return [
            'description' => \sprintf('Position among the %s with the same parent: "first", "last" (default), {"before": id} or {"after": id}.', $what),
            'oneOf' => [
                ['type' => 'string', 'enum' => ['first', 'last']],
                [
                    'type' => 'object',
                    'properties' => [
                        'before' => ['type' => 'integer', 'minimum' => 1],
                        'after' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'minProperties' => 1,
                    'maxProperties' => 1,
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $known documented fields
     *
     * @return array<string, mixed>
     */
    public static function fields(string $table, string $getTool, array $known): array
    {
        return [
            'type' => 'object',
            'description' => \sprintf('Field values with Contao\'s field names of %s (see %s). Dates as ISO 8601, checkboxes as booleans, files as UUID or path. Only fields of the record type are accepted.', $table, $getTool),
            'properties' => $known,
            'additionalProperties' => true,
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, int>|string|null
     *
     * @throws ToolException
     */
    public static function positionArgument(array $arguments): array|string|null
    {
        $position = $arguments['position'] ?? null;

        if (null === $position || \in_array($position, ['first', 'last'], true)) {
            return $position;
        }

        if (\is_array($position) && 1 === \count($position) && (isset($position['before']) || isset($position['after']))) {
            return array_map('intval', $position);
        }

        throw new ToolException(ErrorCode::ValidationFailed, 'Invalid position.', 'Use "first", "last", {"before": id} or {"after": id}.');
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public static function fieldsArgument(array $arguments, bool $required = true): array
    {
        $fields = $arguments['fields'] ?? null;

        if (null === $fields && !$required) {
            return [];
        }

        if (!\is_array($fields) || ($required && [] === $fields) || array_is_list($fields) && [] !== $fields) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass the field values as an object in "fields".', 'Example: {"fields": {"title": "About us"}}.');
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public static function response(WriteResult $result): array
    {
        return [...$result->toArray(), '_untrusted_fields' => ['changes']];
    }
}
