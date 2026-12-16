<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class NcNotificationListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'nc_notification_list';
    }

    public function getDescription(): string
    {
        return 'Lists the notifications of the Notification Center (tl_nc_notification) with type and number of messages. A notification is what a form, registration or newsletter module triggers; connect it to a form with form_update (nc_notification). Details with nc_notification_get.';
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::notification();
    }
}
