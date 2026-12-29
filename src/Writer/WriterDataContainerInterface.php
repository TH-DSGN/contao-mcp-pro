<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

/**
 * What the MCP writer needs from the data container of a table.
 */
interface WriterDataContainerInterface
{
    public function recordId(): int;

    public function setField(string $field, mixed $currentValue): void;

    public function setRecordValue(string $field, mixed $value): void;
}
