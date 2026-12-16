<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\CopyValues;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Writer\WriteResult;

final class FormDuplicateTool extends AbstractEntityTool
{
    public function __construct(
        EntityServices $services,
        private readonly CopyValues $copyValues,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'form_duplicate';
    }

    public function getDescription(): string
    {
        return 'Copies a form (tl_form) with all its fields, like "copy" in the back end. The copy gets a new title and alias; everything else, including e-mail and notification settings, stays the same, so adjust it with form_update afterwards. All-or-nothing; dry_run shows the result without saving.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the form to copy (see form_list).'],
                'title' => ['type' => 'string', 'description' => 'Title of the copy (default: original title plus " (copy)").'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Duplicate form', false, false, false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $this->services->guard->loadDca('tl_form_field');

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $form = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $fields = $this->services->connection->fetchAllAssociative('SELECT * FROM tl_form_field WHERE pid = ? ORDER BY sorting, id', [(int) $form['id']]);

        $values = $this->copyValues->of('tl_form', $form);
        $title = trim((string) ($arguments['title'] ?? ''));
        $values['title'] = '' !== $title ? $title : $form['title'].' (copy)';

        $writer = $this->services->writer;

        /** @var array{0: WriteResult, 1: list<int>} $result */
        $result = $writer->batch(
            $dryRun,
            function () use ($writer, $values, $fields, $context, $dryRun): array {
                $copy = $writer->create('tl_form', [], $values, $context, $dryRun);
                $ids = [];

                foreach ($fields as $field) {
                    $ids[] = $writer->create('tl_form_field', ['pid' => $copy->id], $this->copyValues->of('tl_form_field', $field), $context, $dryRun)->id;
                }

                return [$copy, $ids];
            },
        );

        return [
            ...WriteSchema::response($result[0]),
            'copied_from' => (int) $form['id'],
            'field_count' => \count($result[1]),
            'field_ids' => $dryRun ? [] : $result[1],
        ];
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
