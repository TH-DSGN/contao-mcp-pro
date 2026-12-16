<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NcMessageCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'nc_message_create';
    }

    public function getDescription(): string
    {
        return 'Adds a message to a notification (tl_nc_message): which gateway delivers it, published or not. Use a gateway from nc_gateway_list; then set recipients, subject and texts per language with nc_language_upsert. Nothing is sent.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $fields = \is_array($arguments['fields'] ?? null) ? $arguments['fields'] : [];
        (new GatewayPalette($this->services->connection))->forGateway('tl_nc_message', (int) ($fields['gateway'] ?? 0));

        return parent::execute($arguments, $context);
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::message();
    }
}
