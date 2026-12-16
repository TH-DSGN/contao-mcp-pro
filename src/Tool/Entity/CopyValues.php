<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Contao\StringUtil;
use Contao\Validator;
use ThDsgn\ContaoMcpBundle\Tool\Support\DcaSchema;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;

/**
 * Turns a stored record into writer input for a copy, like the back end "copy"
 * operation: only fields of the active palette, without "doNotCopy" and unique
 * fields, files as UUIDs.
 */
final class CopyValues
{
    private const SKIP = ['id', 'pid', 'ptable', 'sorting', 'tstamp'];

    public function __construct(
        private readonly DcaSchema $schema,
        private readonly RecordPresenter $presenter,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function of(string $table, array $row): array
    {
        $values = [];

        foreach ($this->schema->paletteFields($table, $row) as $field) {
            $config = $this->schema->field($table, $field);

            if (null === $config || \in_array($field, self::SKIP, true) || $this->schema->isHidden($table, $field)) {
                continue;
            }

            $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];

            if (($eval['doNotCopy'] ?? false) || ($eval['unique'] ?? false) || !\array_key_exists($field, $row)) {
                continue;
            }

            $raw = $row[$field];
            $isCheckbox = 'checkbox' === ($config['inputType'] ?? null) && !($eval['multiple'] ?? false);

            if ($isCheckbox) {
                // Copy "off" only where the default would switch it on
                $default = $config['default'] ?? null;

                if ($raw || (!\is_callable($default) && $default)) {
                    $values[$field] = (bool) $raw;
                }

                continue;
            }

            if (null === $raw || '' === $raw) {
                continue;
            }

            $values[$field] = $this->convert($table, $field, $raw);
        }

        // Selectors first, so the writer knows the palette (e.g. "type")
        $selectors = $GLOBALS['TL_DCA'][$table]['palettes']['__selector__'] ?? [];

        if (\is_array($selectors)) {
            $first = array_intersect_key($values, array_flip(array_filter($selectors, 'is_string')));
            $values = [...$first, ...$values];
        }

        return $values;
    }

    private function convert(string $table, string $field, mixed $raw): mixed
    {
        if (\is_string($raw) && Validator::isBinaryUuid($raw)) {
            return StringUtil::binToUuid($raw);
        }

        if (\is_string($raw) && str_starts_with($raw, 'a:')) {
            $data = StringUtil::deserialize($raw);

            if (\is_array($data) && [] !== $data && array_is_list($data) && array_filter($data, static fn (mixed $v): bool => \is_string($v) && Validator::isBinaryUuid($v)) === $data) {
                return array_map(static fn (string $uuid): string => StringUtil::binToUuid($uuid), $data);
            }
        }

        return $this->presenter->value($table, $field, $raw);
    }
}
