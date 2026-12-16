<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

/**
 * What a write did (or would do in a dry run).
 */
final class WriteResult
{
    /**
     * @param array<string, array{old: mixed, new: mixed}> $changes field changes, presented like in read tools
     * @param array<string, list<int>>                     $deleted deleted IDs per table, including children
     * @param array<string, mixed>|null                    $record  the record after the write (null after delete)
     */
    public function __construct(
        public readonly string $table,
        public readonly int $id,
        public readonly string $action,
        public readonly bool $dryRun,
        public readonly array $changes = [],
        public readonly array $deleted = [],
        public readonly array|null $record = null,
        public readonly int|null $undoId = null,
    ) {
    }

    public function changed(): bool
    {
        return [] !== $this->changes || [] !== $this->deleted || 'create' === $this->action;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = ['id' => $this->id, 'action' => $this->action, 'dry_run' => $this->dryRun];

        if ('delete' === $this->action) {
            $data['deleted'] = $this->deleted;
            $data['deleted_count'] = array_sum(array_map(\count(...), $this->deleted));

            if (null !== $this->undoId) {
                $data['undo_id'] = $this->undoId;
            }

            return $data;
        }

        $data['changed'] = $this->changed();
        $data['changes'] = $this->changes;

        return $data;
    }
}
