<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NcGatewayCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'nc_gateway_create';
    }

    public function getDescription(): string
    {
        return 'Creates a Notification Center gateway (tl_nc_gateway). For e-mail use type "mailer" and optionally a mailerTransport from nc_mailer_transports_list (empty = default transport). Nothing is sent.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::gateway();
    }
}
