<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class FormFieldSortTool extends AbstractEntityTool
{
    public function getName(): string
    {
        return 'form_field_sort';
    }

    public function getDescription(): string
    {
        return 'Puts the fields of a form (tl_form_field) into a new order. Pass all field IDs of the form in the desired order (see form_field_list). To place a single new field, use "position" of form_field_create instead.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'form_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the form (see form_list).'],
                'order' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1], 'minItems' => 1, 'description' => 'All field IDs of the form in the new order.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['form_id', 'order'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Sort form fields', false);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $formId = (int) $this->fetchParent((int) ($arguments['form_id'] ?? 0))['id'];
        $order = array_map('intval', \is_array($arguments['order'] ?? null) ? array_values($arguments['order']) : []);
        $current = array_map('intval', $this->services->connection->fetchFirstColumn('SELECT id FROM tl_form_field WHERE pid = ? ORDER BY sorting, id', [$formId]));

        $sortedOrder = $order;
        $sortedCurrent = $current;

        sort($sortedOrder);
        sort($sortedCurrent);

        if ($sortedOrder !== $sortedCurrent) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Pass every field ID of the form exactly once.', \sprintf('The form has the fields %s.', implode(', ', $current)));
        }

        $writer = $this->services->writer;

        $writer->batch(
            $dryRun,
            static function () use ($writer, $order, $formId, $context, $dryRun): void {
                $previous = null;

                foreach ($order as $id) {
                    $writer->move('tl_form_field', $id, ['pid' => $formId], $context, $dryRun, null === $previous ? 'first' : ['after' => $previous]);
                    $previous = $id;
                }
            },
        );

        return ['form_id' => $formId, 'order' => $order, 'changed' => $order !== $current, 'dry_run' => $dryRun];
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
