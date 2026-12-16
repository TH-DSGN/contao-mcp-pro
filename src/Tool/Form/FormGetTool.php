<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class FormGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'form_get';
    }

    public function getDescription(): string
    {
        return 'Returns all settings of one form (tl_form): confirmation, redirect, e-mail, storing and, with the Notification Center, nc_notification. Find the ID with form_list; list the fields with form_field_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
