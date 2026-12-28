<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;

/**
 * Asks an extension that checks its permissions only in the onload callbacks of
 * the back end form, where Contao's voters do not see them. Runs in addition to
 * the voters: it can deny an action, never grant one.
 */
interface RecordAccessInterface
{
    public function isDenied(string $table, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool;
}
