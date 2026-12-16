<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class FormFieldDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'form_field_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a form field. It is stored in the back end undo list ("Restore"). Tokens of notifications that use the field name (form_<name>) stop working.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::field();
    }
}
