<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use ThDsgn\ContaoMcpBundle\Security\RecordAccessInterface;

/**
 * If a user may only see the orders of some member groups, the back end list of Isotope
 * hides guest orders unless they are allowed as well. The voter of Isotope skips orders
 * without a member, so this asks for the same permission again.
 */
final class OrderAccess implements RecordAccessInterface
{
    /**
     * IsotopeCorePermissions::USER_CAN_ACCESS_ORDERS_OF_MEMBER_GROUP.
     */
    private const MEMBER_GROUPS = 'contao_user.iso_member_groups';

    private const GUESTS = -1;

    public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker)
    {
    }

    public function isDenied(string $table, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if (OrderEntities::ORDER !== $table || $action instanceof CreateAction || (int) ($action->getCurrent()['member'] ?? 0) > 0) {
            return false;
        }

        // Without a subject: whether the user is limited to some member groups
        return $this->authorizationChecker->isGranted(self::MEMBER_GROUPS) && !$this->authorizationChecker->isGranted(self::MEMBER_GROUPS, self::GUESTS);
    }
}
