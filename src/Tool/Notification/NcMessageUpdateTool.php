<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NcMessageUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'nc_message_update';
    }

    public function getDescription(): string
    {
        return 'Changes a message of a notification (tl_nc_message), e.g. gateway, published, priority or template. Only the passed fields change; each save creates a version. Texts are changed with nc_language_upsert; find the ID with nc_notification_get.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $fields = \is_array($arguments['fields'] ?? null) ? $arguments['fields'] : [];
        $gateway = $fields['gateway'] ?? $this->services->connection->fetchOne('SELECT gateway FROM tl_nc_message WHERE id = ?', [(int) ($arguments['id'] ?? 0)]);
        (new GatewayPalette($this->services->connection))->forGateway('tl_nc_message', \is_scalar($gateway) ? (int) $gateway : 0);

        return parent::execute($arguments, $context);
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::message();
    }
}
