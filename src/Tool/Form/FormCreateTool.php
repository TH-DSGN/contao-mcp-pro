<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class FormCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'form_create';
    }

    public function getDescription(): string
    {
        return 'Creates a form (tl_form). Then add fields with form_field_create, connect a notification (nc_notification) or e-mail, and check everything with form_test. To start from an existing form, use form_duplicate.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
