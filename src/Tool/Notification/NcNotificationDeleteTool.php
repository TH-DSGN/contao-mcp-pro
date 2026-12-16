<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class NcNotificationDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'nc_notification_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a notification (tl_nc_notification) with all messages and languages; undo is possible in the back end. Before calling it, read the notification with nc_notification_get and check used_by. If forms or modules use it, do NOT remove it from them on your own: tell the user which forms and modules use it (they will stop sending these e-mails) and ask for confirmation. Only after the user agreed, remove it from them (form_update with nc_notification 0; modules only in the back end) and then delete it. Refused with blocked_by_usage while it is still used. Use dry_run to preview.';
    }

    public function getInputSchema(): array
    {
        // Forms and modules must be unlinked first, never deleted around
        $schema = parent::getInputSchema();
        unset($schema['properties']['ignore_references']);

        return $schema;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $id = (int) ($arguments['id'] ?? 0);
        $this->fetchReadable($id);

        $usages = (new NotificationUsage($this->services->connection, $this->services->guard))->find($id);

        if ([] !== $usages) {
            throw new ToolException(ErrorCode::BlockedByUsage, \sprintf('Notification %d is still used by %s. These would stop sending their e-mails.', $id, NotificationUsage::describe($usages)), 'Name these forms and modules to the user and ask whether to remove the notification from them. Only after the user agreed: form_update with nc_notification 0 (modules only in the back end), then delete again.');
        }

        return parent::execute(['id' => $id, 'dry_run' => (bool) ($arguments['dry_run'] ?? false)], $context);
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::notification();
    }
}
