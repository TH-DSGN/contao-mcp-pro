<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use Contao\StringUtil;
use Contao\Validator;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Writer\InputEncoder;

/**
 * Turns a database row into a structured tool result based on the DCA: no raw
 * serialized data, binary UUIDs as UUID plus path, toggles as booleans, dates as
 * ISO 8601.
 */
class RecordPresenter
{
    private const DATE_RGXP = ['date', 'time', 'datim'];

    /**
     * @param object|null $virtualFieldsHandler Contao\CoreBundle\DataContainer\VirtualFieldsHandler (Contao 5.7+)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly DcaSchema $schema,
        private readonly object|null $virtualFieldsHandler = null,
        private readonly InputEncoder|null $encoder = null,
        private readonly Relations|null $relations = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{0: array<string, mixed>, 1: list<string>} the record and its untrusted field names
     */
    public function present(string $table, array $row): array
    {
        $row = $this->expandVirtualFields($table, $row);
        $relations = $this->relations?->fields($table) ?? [];

        foreach ($relations as $name) {
            $row[$name] = $this->relations->present($table, $name, $row);
        }

        $names = $this->schema->relevantFields($table, $row);
        $record = [];

        foreach ($names as $name) {
            $record[$name] = $this->value($table, $name, $row[$name] ?? null);
        }

        return [$record, array_values(array_unique([...$this->schema->untrustedFields($table, $names), ...array_intersect($relations, $names)]))];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public function expandVirtualFields(string $table, array $row): array
    {
        if (null === $this->virtualFieldsHandler || !method_exists($this->virtualFieldsHandler, 'expandFields')) {
            return $row;
        }

        $expanded = $this->virtualFieldsHandler->expandFields($row, $table);

        return \is_array($expanded) ? $expanded : $row;
    }

    /**
     * The fields among $names that hold editorial or visitor text.
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    public function untrustedFields(string $table, array $names): array
    {
        return $this->schema->untrustedFields($table, $names);
    }

    public function value(string $table, string $name, mixed $value): mixed
    {
        if (null === $value) {
            return null;
        }

        if (\in_array($name, ['id', 'pid', 'sorting'], true)) {
            return (int) $value;
        }

        if ('tstamp' === $name) {
            return self::isoDate($value);
        }

        $config = $this->schema->field($table, $name) ?? [];
        $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];
        $inputType = $config['inputType'] ?? null;

        // Fields with a storage format of their own (set by a DCA adjuster)
        if (($eval['mcpPresent'] ?? null) instanceof \Closure) {
            return $eval['mcpPresent'](StringUtil::deserialize($value));
        }

        if ('checkbox' === $inputType && !($eval['multiple'] ?? false)) {
            return (bool) $value;
        }

        if (($eval['mcpJson'] ?? false) && \is_string($value)) {
            $json = json_decode($value, true);

            if (!\is_array($json)) {
                return $value;
            }

            // Fields with several values are serialized inside the JSON
            array_walk_recursive(
                $json,
                static function (mixed &$item): void {
                    if (\is_string($item) && str_starts_with($item, 'a:')) {
                        $item = @StringUtil::deserialize($item);
                    }
                },
            );

            return $json;
        }

        if (\in_array($eval['rgxp'] ?? null, self::DATE_RGXP, true)) {
            if ('' === $value || !is_numeric($value)) {
                return '' === $value ? null : $value;
            }

            // Like the back end form: a date field shows the date, a time field the time
            return match ($eval['rgxp']) {
                'date' => date('Y-m-d', (int) $value),
                'time' => date('H:i', (int) $value),
                default => self::isoDate($value),
            };
        }

        if (\is_string($value) && Validator::isBinaryUuid($value)) {
            return $this->files([$value])[0];
        }

        // Contao 5 stores plain text HTML-encoded; show it like the back end form
        $decode = \is_string($value) && null !== $this->encoder && $this->encoder->usesLegacyEncoding() && !DcaSchema::allowsHtml($config) && !($eval['useRawRequestData'] ?? false);

        if (\is_string($value) && str_starts_with($value, 'a:')) {
            $data = StringUtil::deserialize($value);

            if (\is_array($data)) {
                return $this->convertNested($decode ? $this->decodeRows($config, $data) : $data);
            }
        }

        if (\is_string($value) && '' !== $value && DcaSchema::isIntegerColumn($config) && preg_match('/^-?\d+$/', $value)) {
            return (int) $value;
        }

        return $decode ? InputEncoder::decode($value) : $value;
    }

    /**
     * Resolves binary UUIDs to {uuid, path}.
     *
     * @param list<string> $uuids
     *
     * @return list<array{uuid: string, path: string|null}>
     */
    public function files(array $uuids): array
    {
        if ([] === $uuids) {
            return [];
        }

        $paths = [];

        foreach ($this->connection->fetchAllAssociative('SELECT uuid, path FROM tl_files WHERE uuid IN (?)', [$uuids], [ArrayParameterType::BINARY]) as $file) {
            $paths[(string) $file['uuid']] = (string) $file['path'];
        }

        return array_map(static fn (string $uuid): array => ['uuid' => StringUtil::binToUuid($uuid), 'path' => $paths[$uuid] ?? null], $uuids);
    }

    public static function isoDate(mixed $timestamp): string|null
    {
        if (null === $timestamp || '' === $timestamp || !is_numeric($timestamp)) {
            return null;
        }

        return date(DATE_ATOM, (int) $timestamp);
    }

    /**
     * Rows of a rowWizard or multiColumnWizard: only decode the fields without HTML.
     *
     * @param array<string, mixed> $config
     * @param array<mixed>         $data
     *
     * @return array<mixed>
     */
    private function decodeRows(array $config, array $data): array
    {
        $fields = $config['fields'] ?? $config['eval']['fields'] ?? $config['eval']['columnFields'] ?? null;

        if (!\is_array($fields)) {
            return InputEncoder::decode($data);
        }

        foreach ($data as $i => $row) {
            if (!\is_array($row)) {
                $data[$i] = \is_string($row) ? InputEncoder::decode($row) : $row;

                continue;
            }

            foreach ($row as $key => $value) {
                $field = \is_array($fields[$key] ?? null) ? $fields[$key] : [];

                if (DcaSchema::allowsHtml($field) || ($field['eval']['useRawRequestData'] ?? false)) {
                    continue;
                }

                if (\is_array($value)) {
                    $data[$i][$key] = $this->decodeRows($field, $value);
                } elseif (\is_string($value)) {
                    $data[$i][$key] = InputEncoder::decode($value);
                }
            }
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function convertNested(array $data): array
    {
        $binary = array_values(array_filter($data, static fn (mixed $item): bool => \is_string($item) && Validator::isBinaryUuid($item)));

        if ([] !== $binary && \count($binary) === \count($data) && !\is_string(array_key_first($data))) {
            return $this->files($binary);
        }

        foreach ($data as $key => $item) {
            if (\is_string($item) && Validator::isBinaryUuid($item)) {
                $data[$key] = StringUtil::binToUuid($item);
            } elseif (\is_array($item)) {
                $data[$key] = $this->convertNested($item);
            }
        }

        return $data;
    }
}
