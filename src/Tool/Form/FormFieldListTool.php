<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class FormFieldListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'form_field_list';
    }

    public function getDescription(): string
    {
        return 'Lists the fields of forms (tl_form_field) in form order, usually of one form (form_id), with type, name, label and whether they are mandatory. Use form_field_get for all settings.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
