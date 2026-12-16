<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Usage;

/**
 * One place that points to a record or file.
 */
final class Usage
{
    public function __construct(
        public readonly string $table,
        public readonly int|null $id,
        public readonly string|null $title,
        public readonly string $field,
        public readonly string $kind,
        public readonly string $targetTable,
        public readonly int|null $targetId,
        public readonly string|null $targetPath,
        public readonly bool $visible,
    ) {
    }

    public function key(): string
    {
        return implode('|', [$this->table, (string) $this->id, $this->field, $this->targetTable, (string) $this->targetId, (string) $this->targetPath]);
    }

    /**
     * Short English description, e.g. 'tl_content 12 "Intro" (field text, insert tag)'.
     */
    public function describe(): string
    {
        if ('file' === $this->table) {
            return \sprintf('template_reference' === $this->kind ? 'template %s (extends or includes it)' : 'file %s (contains the path)', $this->field);
        }

        if (!$this->visible) {
            return \sprintf('%s %d (not visible to you)', $this->table, (int) $this->id);
        }

        return \sprintf('%s %d%s (field %s%s)', $this->table, (int) $this->id, '' === (string) $this->title ? '' : ' "'.$this->title.'"', $this->field, 'field' === $this->kind ? '' : ', '.str_replace('_', ' ', $this->kind));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        if ('file' === $this->table) {
            return ['type' => 'file', 'path' => $this->field, 'kind' => $this->kind, 'target' => $this->targetPath];
        }

        return [
            'table' => $this->table,
            'id' => $this->id,
            'title' => $this->visible ? $this->title : null,
            'field' => $this->visible ? $this->field : null,
            'kind' => $this->kind,
            'target' => null !== $this->targetPath ? $this->targetPath : ['table' => $this->targetTable, 'id' => $this->targetId],
            'visible' => $this->visible,
        ];
    }
}
