<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;

final class NcGatewayGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'nc_gateway_get';
    }

    public function getDescription(): string
    {
        return 'Returns one Notification Center gateway (tl_nc_gateway) with type and mailer transport. Find the ID with nc_gateway_list.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::gateway();
    }
}
