<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Parses the "from" and "to" arguments of date range filters.
 */
final class DateArgument
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function rangeProperties(string $what): array
    {
        return [
            'from' => ['type' => 'string', 'description' => \sprintf('Only %s on or after this ISO 8601 date, e.g. "2026-01-01".', $what)],
            'to' => ['type' => 'string', 'description' => \sprintf('Only %s on or before this ISO 8601 date (the whole day counts).', $what)],
        ];
    }

    /**
     * @param bool $endOfDay a plain date means the end of that day
     *
     * @throws ToolException
     */
    public static function timestamp(mixed $value, bool $endOfDay): int
    {
        $string = \is_string($value) ? trim($value) : '';

        if ('' === $string) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass a date such as "2026-12-31".');
        }

        try {
            $date = new \DateTimeImmutable($string);
        } catch (\Exception) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a valid date.', $string), 'Use an ISO 8601 date such as "2026-12-31".');
        }

        if ($endOfDay && 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $string)) {
            $date = $date->setTime(23, 59, 59);
        }

        return $date->getTimestamp();
    }
}
