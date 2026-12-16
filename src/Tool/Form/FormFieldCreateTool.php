<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class FormFieldCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'form_field_create';
    }

    public function getDescription(): string
    {
        return 'Adds a field to a form (tl_form_field). Required: type; most types also need name and label. Options of select/radio/checkbox fields as [{"value": "a", "label": "A"}]. "position" sets the place in the form (default: last); remember a submit field. Check the result with form_test.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
