<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\DataContainer;
use Contao\DC_Folder;
use Contao\DC_Table;
use Isotope\CoreBundle\DataContainer\ProductData;

/**
 * The data container handed to DCA callbacks when the MCP writer saves a record.
 * Many core listeners require a DC_Table, so it extends it.
 */
final class McpDataContainer extends DC_Table implements WriterDataContainerInterface
{
    use McpDataContainerTrait;

    /**
     * The data container for a table. Listeners of some extensions require the driver
     * of the extension.
     *
     * @param array<string, mixed> $row
     */
    public static function forTable(string $table, int $id, array $row = []): DataContainer&WriterDataContainerInterface
    {
        $driver = $GLOBALS['TL_DCA'][$table]['config']['dataContainer'] ?? null;

        if (\is_string($driver) && class_exists(ProductData::class) && is_a($driver, ProductData::class, true)) {
            return new IsotopeProductDataContainer($table, $id, $row);
        }

        return new self($table, $id, $row);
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
}
