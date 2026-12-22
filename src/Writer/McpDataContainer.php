<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\Backend;
use Contao\DC_Folder;
use Contao\DC_Table;

/**
 * The data container handed to DCA callbacks when the MCP writer saves a record. Many
 * core listeners require a DC_Table, so it extends it, but skips the constructor that
 * reads the back end request: table, ID, field and value are set directly.
 */
final class McpDataContainer extends DC_Table
{
    private readonly int|string $callbackId;

    /**
     * @param array<string, mixed> $row
     */
    public function __construct(string $table, int $id, array $row = [])
    {
        // Skip DC_Table::__construct(), it handles the back end request
        Backend::__construct();

        $this->strTable = $table;
        $this->intId = $id;
        $this->callbackId = self::callbackId($table, $id, $row);
        $this->objActiveRecord = (object) $row;
        $this->intCurrentPid = (int) ($row['pid'] ?? 0);

        $config = $GLOBALS['TL_DCA'][$table]['config'] ?? [];

        $this->ptable = $config['dynamicPtable'] ?? false ? ($row['ptable'] ?? null) : ($config['ptable'] ?? null);
        $this->ctable = $config['ctable'] ?? null;
    }

    /**
     * @param string $strKey
     */
    public function __get($strKey): mixed
    {
        return 'id' === $strKey ? $this->callbackId : parent::__get($strKey);
    }

    /**
     * The ID callbacks see in $dc->id: the path for tables of the file manager
     * (DC_Folder), like in the back end, otherwise the record ID.
     *
     * @param array<string, mixed> $row
     */
    public static function callbackId(string $table, int $id, array $row): int|string
    {
        $driver = $GLOBALS['TL_DCA'][$table]['config']['dataContainer'] ?? null;

        if (\is_string($driver) && is_a($driver, DC_Folder::class, true) && \is_string($row['path'] ?? null) && '' !== $row['path']) {
            return $row['path'];
        }

        return $id;
    }

    public function recordId(): int
    {
        return (int) $this->intId;
    }

    public function setField(string $field, mixed $currentValue): void
    {
        $this->strField = $field;
        $this->strInputName = $field;
        $this->varValue = $currentValue;
    }

    public function setRecordValue(string $field, mixed $value): void
    {
        if (\is_object($this->objActiveRecord)) {
            $this->objActiveRecord->{$field} = $value;
        }
    }

    /**
     * The current database row.
     *
     * @return array<string, mixed>|null
     */
    public function getActiveRecord(): array|null
    {
        self::clearCurrentRecordCache($this->intId, $this->strTable);

        return $this->getCurrentRecord();
    }

    /**
     * Values are stored by the RecordWriter.
     *
     * @param bool $blnSkipFormSubmitCheck
     */
    protected function save($varValue, $blnSkipFormSubmitCheck = false): void
    {
    }
}
