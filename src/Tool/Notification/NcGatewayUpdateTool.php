<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NcGatewayUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'nc_gateway_update';
    }

    public function getDescription(): string
    {
        return 'Changes a Notification Center gateway (tl_nc_gateway), e.g. title or mailer transport. Only the passed fields change; each save creates a version.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::gateway();
    }
}
