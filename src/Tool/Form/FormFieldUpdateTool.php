<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class FormFieldUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'form_field_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a form field (tl_form_field), e.g. label, mandatory, validation (rgxp) or options. Only the passed fields change; each save creates a version. Read the current values with form_field_get; reorder fields with form_field_sort.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
