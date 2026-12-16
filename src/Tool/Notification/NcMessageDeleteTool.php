<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;

final class NcMessageDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'nc_message_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes one message of a notification (tl_nc_message) together with its languages; undo is possible in the back end. Find the ID with nc_notification_get. Use dry_run to preview.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::message();
    }
}
