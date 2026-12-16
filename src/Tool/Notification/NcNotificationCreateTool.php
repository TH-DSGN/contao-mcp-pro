<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;

final class NcNotificationCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'nc_notification_create';
    }

    public function getDescription(): string
    {
        return 'Creates a notification (tl_nc_notification) of a type such as "core_form" (types and tokens: nc_tokens_list). Then add a message with nc_message_create and its texts with nc_language_upsert. Nothing is sent.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::notification();
    }
}
