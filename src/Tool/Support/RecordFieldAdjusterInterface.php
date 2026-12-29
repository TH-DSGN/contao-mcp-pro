<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

/**
 * Changes the settings of a field for a single record, if an extension stores
 * them in the database instead of the DCA (e.g. the mandatory attributes of an
 * Isotope product type).
 */
interface RecordFieldAdjusterInterface
{
    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed> "eval" settings that replace those of the DCA
     */
    public function evalFor(string $table, string $field, array $row): array;
}
