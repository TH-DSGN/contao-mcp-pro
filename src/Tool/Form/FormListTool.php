<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class FormListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'form_list';
    }

    public function getDescription(): string
    {
        return 'Lists the forms of the form generator (tl_form) the user may edit, with their number of fields and what happens on submit (e-mail, storing, redirect). Next: form_field_list with form_id, or form_test to try a form.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
