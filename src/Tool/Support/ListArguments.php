<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * The common arguments of every list tool: limit, offset, q, filters,
 * updated_after and updated_before (briefing, section 5).
 */
final class ListArguments
{
    public const DEFAULT_LIMIT = 50;
    public const MAX_LIMIT = 200;

    /**
     * @param array<string, mixed> $filters
     */
    public function __construct(
        public readonly int $limit = self::DEFAULT_LIMIT,
        public readonly int $offset = 0,
        public readonly string|null $q = null,
        public readonly array $filters = [],
        public readonly int|null $updatedAfter = null,
        public readonly int|null $updatedBefore = null,
    ) {
    }

    /**
     * JSON schema properties shared by all list tools.
     *
     * @param array<string, mixed> $filterProperties schema of the allowed filters
     *
     * @return array<string, mixed>
     */
    public static function schemaProperties(string $qFields, array $filterProperties): array
    {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT, 'description' => 'Maximum number of items to return.'],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Number of items to skip, for paging.'],
            'q' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Case-insensitive text search in '.$qFields.'.'],
            'filters' => [
                'type' => 'object',
                'properties' => [] === $filterProperties ? new \stdClass() : $filterProperties,
                'additionalProperties' => false,
                'description' => 'Exact-match filters.',
            ],
            'updated_after' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Only items changed after this ISO 8601 date/time.'],
            'updated_before' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Only items changed before this ISO 8601 date/time.'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @throws ToolException
     */
    public static function fromArguments(array $arguments): self
    {
        $q = isset($arguments['q']) && \is_string($arguments['q']) ? trim($arguments['q']) : '';

        return new self(
            max(1, min(self::MAX_LIMIT, (int) ($arguments['limit'] ?? self::DEFAULT_LIMIT))),
            max(0, (int) ($arguments['offset'] ?? 0)),
            '' === $q ? null : $q,
            \is_array($arguments['filters'] ?? null) ? $arguments['filters'] : [],
            self::parseDate($arguments['updated_after'] ?? null, 'updated_after'),
            self::parseDate($arguments['updated_before'] ?? null, 'updated_before'),
        );
    }

    public function matchesUpdated(int $tstamp): bool
    {
        return (null === $this->updatedAfter || $tstamp > $this->updatedAfter)
            && (null === $this->updatedBefore || $tstamp < $this->updatedBefore);
    }

    /**
     * @param list<string|null> $haystacks
     */
    public function matchesQuery(array $haystacks): bool
    {
        if (null === $this->q) {
            return true;
        }

        foreach ($haystacks as $haystack) {
            if (null !== $haystack && false !== mb_stripos($haystack, $this->q)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return array{items: list<T>, count: int, total: int, offset: int, limit: int}
     */
    public function paginate(array $items): array
    {
        $slice = \array_slice($items, $this->offset, $this->limit);

        return [
            'items' => $slice,
            'count' => \count($slice),
            'total' => \count($items),
            'offset' => $this->offset,
            'limit' => $this->limit,
        ];
    }

    private static function parseDate(mixed $value, string $name): int|null
    {
        if (null === $value || '' === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" must be an ISO 8601 date/time string.', $name));
        }

        try {
            return (new \DateTimeImmutable($value))->getTimestamp();
        } catch (\Exception) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a valid ISO 8601 date/time.', $name), 'Example: 2026-12-01T00:00:00+01:00');
        }
    }
}
