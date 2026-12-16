<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class FormUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'form_update';
    }

    public function getDescription(): string
    {
        return 'Changes settings of a form (tl_form), e.g. title, redirect page, confirmation, e-mail or nc_notification. Only the passed fields change; each save creates a version. Read the current values with form_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
