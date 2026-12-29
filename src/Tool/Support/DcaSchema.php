<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use Contao\DataContainer;
use Contao\System;
use ThDsgn\ContaoMcpBundle\Writer\McpDataContainer;

/**
 * Read access to the loaded DCA of a table: field configuration, palettes
 * and which fields carry editorial text. The DCA must have been loaded
 * before (PermissionGuard::loadDca()).
 */
class DcaSchema
{
    /**
     * DCA key for field changes of single record types: type => field => configuration.
     */
    public const OVERRIDES = 'mcp_type_overrides';

    /**
     * DCA key for fields without a column whose values are in a relation table, see
     * Relations::relation(). Set by DCA adjusters.
     */
    public const RELATION = 'mcp_relation';

    /**
     * Input types whose values are written by editors or visitors and must be treated
     * as untrusted text (prompt injection).
     */
    private const TEXT_INPUT_TYPES = ['text', 'textarea', 'inputUnit', 'listWizard', 'keyValueWizard', 'tableWizard', 'metaWizard', 'optionWizard'];

    private const CORE_FIELDS = ['id', 'pid', 'ptable', 'sorting', 'tstamp', 'type'];

    /**
     * @param iterable<RecordFieldAdjusterInterface> $recordFieldAdjusters
     */
    public function __construct(private readonly iterable $recordFieldAdjusters = [])
    {
    }

    public function isLoaded(string $table): bool
    {
        return \is_array($GLOBALS['TL_DCA'][$table]['fields'] ?? null);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function fields(string $table): array
    {
        $fields = $GLOBALS['TL_DCA'][$table]['fields'] ?? [];

        return \is_array($fields) ? array_filter($fields, \is_array(...)) : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function field(string $table, string $name): array|null
    {
        return $this->fields($table)[$name] ?? null;
    }

    /**
     * The field configuration for one record. Extensions may change a field for
     * single record types (e.g. a custom element that makes a file optional); DCA
     * adjusters store these changes under OVERRIDES, as the DCA itself is shared by
     * all types.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    public function recordField(string $table, string $name, array $row): array|null
    {
        $config = $this->field($table, $name);

        if (null !== $config) {
            foreach ($this->recordFieldAdjusters as $adjuster) {
                $config['eval'] = [...\is_array($config['eval'] ?? null) ? $config['eval'] : [], ...$adjuster->evalFor($table, $name, $row)];
            }
        }

        $type = $row['type'] ?? null;
        $override = \is_string($type) ? ($GLOBALS['TL_DCA'][$table][self::OVERRIDES][$type][$name] ?? null) : null;

        if (null === $config || !\is_array($override)) {
            return $config;
        }

        if (\is_array($config['eval'] ?? null) && \is_array($override['eval'] ?? null)) {
            $override['eval'] = [...$config['eval'], ...$override['eval']];
        }

        return [...$config, ...$override];
    }

    /**
     * Fields the back end never shows (passwords, doNotShow, hideInput).
     */
    public function isHidden(string $table, string $name): bool
    {
        $config = $this->field($table, $name) ?? [];

        return 'password' === ($config['inputType'] ?? null)
            || ($config['eval']['doNotShow'] ?? false)
            || ($config['eval']['hideInput'] ?? false);
    }

    public function isUntrusted(string $table, string $name): bool
    {
        $config = $this->field($table, $name) ?? [];

        if (self::isIntegerColumn($config) || \in_array($config['eval']['rgxp'] ?? null, ['date', 'time', 'datim', 'digit', 'natural', 'prcnt'], true)) {
            return false;
        }

        return \in_array($config['inputType'] ?? null, self::TEXT_INPUT_TYPES, true) || ($config['eval']['rte'] ?? false);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    public function untrustedFields(string $table, array $names): array
    {
        return array_values(array_filter($names, fn (string $name): bool => $this->isUntrusted($table, $name)));
    }

    /**
     * The fields relevant for a record, in back end order: core fields, then the
     * fields of the active palette and its active subpalettes. Hidden fields are left
     * out. Falls back to all fields with a database column.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    public function relevantFields(string $table, array $row): array
    {
        $fields = $this->fields($table);
        $names = array_values(array_filter(self::CORE_FIELDS, static fn (string $name): bool => \array_key_exists($name, $row)));
        $palette = $this->paletteFields($table, $row);

        if ([] === $palette) {
            $palette = array_keys(array_filter($fields, static fn (array $config): bool => isset($config['sql'])));
        }

        foreach ($palette as $name) {
            // Fields without a column (e.g. the SERP preview) only exist in the back end form
            if (!isset($fields[$name]) || (!isset($fields[$name]['sql']) && !\array_key_exists($name, $row)) || \in_array($name, $names, true) || $this->isHidden($table, $name)) {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * Resolves the palette like Contao's PaletteBuilder::getPalette(): the selector
     * values are combined to find the palette name, active selectors include their
     * subpalettes, then the onpalette callbacks adjust it (e.g. the section headline
     * of elements in an accordion).
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    public function paletteFields(string $table, array $row, DataContainer|null $dc = null): array
    {
        $palettes = $GLOBALS['TL_DCA'][$table]['palettes'] ?? [];
        $allSubpalettes = $GLOBALS['TL_DCA'][$table]['subpalettes'] ?? [];

        if (!\is_array($palettes)) {
            return [];
        }

        $allSubpalettes = \is_array($allSubpalettes) ? $allSubpalettes : [];
        $palette = \is_string($palettes['default'] ?? null) ? $palettes['default'] : '';
        $selectors = \is_array($palettes['__selector__'] ?? null) ? $palettes['__selector__'] : [];

        if ([] !== $selectors) {
            $values = [];
            $subpalettes = [];

            foreach ($selectors as $name) {
                if (!\is_string($name)) {
                    continue;
                }

                $trigger = $row[$name] ?? null;

                if ($this->isToggle($table, $name)) {
                    if ($trigger) {
                        $values[] = $name;

                        if (\is_string($allSubpalettes[$name] ?? null)) {
                            $subpalettes[$name] = $allSubpalettes[$name];
                        }
                    }

                    continue;
                }

                $trigger = \is_scalar($trigger) ? (string) $trigger : '';

                if ('' !== $trigger) {
                    $values[] = $trigger;
                }

                if (\is_string($allSubpalettes[$name.'_'.$trigger] ?? null)) {
                    $subpalettes[$name] = $allSubpalettes[$name.'_'.$trigger];
                }
            }

            if ([] === $values) {
                $names = ['default'];
            } elseif (\count($values) > 1) {
                // Selectors that only trigger subpalettes do not take part in the name
                $values = array_filter($values, static fn (string $value): bool => !isset($allSubpalettes[$value]));
                $names = self::combiner($values);
            } else {
                $names = [$values[0]];
            }

            foreach ($names as $paletteName) {
                if (\is_string($palettes[$paletteName] ?? null)) {
                    $palette = $palettes[$paletteName];
                    break;
                }
            }

            foreach ($subpalettes as $key => $subpalette) {
                $palette = (string) preg_replace('/\b'.preg_quote($key, '/').'\b/i', $key.',['.$key.'],'.$subpalette.',[EOF]', $palette);
            }
        }

        $fields = array_values(array_unique(self::split($palette)));

        return $this->applyPaletteCallbacks($table, $row, $palette, $fields, $dc);
    }

    /**
     * Runs the onpalette callbacks of the table like the back end form does. Fields a
     * callback adds are only kept if they have a database column: fields without one
     * only exist in the back end form (e.g. the permission widget of root records)
     * and must not become writable. If a callback fails, the static palette is used.
     *
     * @param array<string, mixed> $row
     * @param list<string>         $fields
     *
     * @return list<string>
     */
    private function applyPaletteCallbacks(string $table, array $row, string $palette, array $fields, DataContainer|null $dc): array
    {
        $callbacks = $GLOBALS['TL_DCA'][$table]['config']['onpalette_callback'] ?? null;

        if (!\is_array($callbacks) || [] === $callbacks) {
            return $fields;
        }

        $id = (int) ($row['id'] ?? 0);

        // Callbacks read the record from the database, a record that is not saved yet
        // has no palette changes
        if (null === $dc) {
            if ($id < 1) {
                return $fields;
            }

            $dc = McpDataContainer::forTable($table, $id, $row);
        }

        if ($id > 0) {
            DataContainer::clearCurrentRecordCache($id, $table);
        }

        try {
            foreach ($callbacks as $callback) {
                if (\is_array($callback)) {
                    $palette = System::importStatic($callback[0])->{$callback[1]}($palette, $dc);
                } elseif (\is_callable($callback)) {
                    $palette = $callback($palette, $dc);
                }

                if (!\is_string($palette)) {
                    return $fields;
                }
            }
        } catch (\Throwable) {
            return $fields;
        }

        $config = $this->fields($table);

        return array_values(array_filter(
            array_unique(self::split($palette)),
            static fn (string $name): bool => \in_array($name, $fields, true) || isset($config[$name]['sql']) || isset($config[$name][self::RELATION]),
        ));
    }

    /**
     * All ordered combinations of the selector values, in the same order as
     * Contao's PaletteBuilder::combiner()).
     *
     * @param array<string> $names
     *
     * @return list<string>
     */
    public static function combiner(array $names): array
    {
        $return = [''];

        foreach (array_values(\array_slice($names, 0, 12)) as $name) {
            $buffer = [];

            foreach ($return as $k => $v) {
                $buffer[] = 0 === $k % 2 ? $v : $v.$name;
                $buffer[] = 0 === $k % 2 ? $v.$name : $v;
            }

            $return = $buffer;
        }

        return array_values(array_filter($return, static fn (string $name): bool => '' !== $name));
    }

    /**
     * Same rule as Widget::getAttributesFromDca(): the field keeps HTML.
     *
     * @param array<string, mixed> $config
     */
    public static function allowsHtml(array $config): bool
    {
        $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];

        if (!empty($eval['preserveTags'])) {
            return true;
        }

        if (isset($eval['allowHtml'])) {
            return (bool) $eval['allowHtml'];
        }

        $rte = \is_string($eval['rte'] ?? null) ? $eval['rte'] : '';

        return 'ace|html' === $rte || str_starts_with($rte, 'tiny');
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function isIntegerColumn(array $config): bool
    {
        $sql = $config['sql'] ?? null;

        if (\is_string($sql)) {
            return 1 === preg_match('/^\s*(tiny|small|medium|big)?int\b/i', $sql);
        }

        return \is_array($sql) && \in_array($sql['type'] ?? null, ['integer', 'smallint', 'bigint'], true);
    }

    private function isToggle(string $table, string $name): bool
    {
        $config = $this->field($table, $name) ?? [];

        return 'checkbox' === ($config['inputType'] ?? null) && !($config['eval']['multiple'] ?? false);
    }

    /**
     * @return list<string>
     */
    private static function split(string $palette): array
    {
        $names = [];

        foreach (preg_split('/[;,]/', $palette) ?: [] as $token) {
            $token = trim($token);

            if ('' === $token || str_starts_with($token, '{') || str_starts_with($token, '[')) {
                continue;
            }

            $names[] = $token;
        }

        return $names;
    }
}
