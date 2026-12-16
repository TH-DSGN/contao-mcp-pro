<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NcGatewayListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'nc_gateway_list';
    }

    public function getDescription(): string
    {
        return 'Lists the gateways of the Notification Center (tl_nc_gateway): how notifications are delivered, usually e-mail via a mailer transport. Messages of a notification (nc_message_create) need a gateway ID from here.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::gateway();
    }
}
