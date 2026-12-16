<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;

final class NcNotificationUpdateTool extends EntityUpdateTool
{
    public function getName(): string
    {
        return 'nc_notification_update';
    }

    public function getDescription(): string
    {
        return 'Changes the title or type of a notification (tl_nc_notification). Only the passed fields change; each save creates a version. Messages and texts are changed with nc_message_update and nc_language_upsert.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::notification();
    }
}
