<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class FormDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'form_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a form with all its fields. Everything is stored in the back end undo list ("Restore"). Run with dry_run first; check that no content element or module still uses the form.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }
}
