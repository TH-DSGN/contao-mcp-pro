<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class FormFieldGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'form_field_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one form field (tl_form_field), e.g. options, validation and default value. Find the ID with form_field_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
