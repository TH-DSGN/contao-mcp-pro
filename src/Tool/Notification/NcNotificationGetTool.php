<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class NcNotificationGetTool extends EntityGetTool
{
    public function getName(): string
    {
        return 'nc_notification_get';
    }

    public function getDescription(): string
    {
        return 'Returns one notification (tl_nc_notification) with all messages (gateway, published) and their languages (recipients, sender, subject, texts, attachments), and used_by: the forms and modules that send it. Find the ID with nc_notification_list; change texts with nc_language_upsert, messages with nc_message_update.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $result = parent::execute($arguments, $context);
        $result['_untrusted_fields'] = [...(array) ($result['_untrusted_fields'] ?? []), 'messages', 'used_by'];

        return $result;
    }

    protected function createDefinition(): EntityDefinition
    {
        return NotificationEntities::notification();
    }

    protected function extra(array $row): array
    {
        $connection = $this->services->connection;
        $palette = new GatewayPalette($connection);

        foreach (['tl_nc_message', 'tl_nc_language', 'tl_nc_gateway'] as $table) {
            $this->services->guard->loadDca($table);
        }

        $messages = [];

        foreach ($connection->fetchAllAssociative('SELECT * FROM tl_nc_message WHERE pid = ? ORDER BY sorting, id', [(int) $row['id']]) as $message) {
            $palette->forGateway('tl_nc_message', (int) $message['gateway']);
            [$record] = $this->services->presenter->present('tl_nc_message', $message);

            $gateway = $connection->fetchAssociative('SELECT id, title, type FROM tl_nc_gateway WHERE id = ?', [(int) $message['gateway']]);
            $record['gateway'] = false === $gateway ? null : ['id' => (int) $gateway['id'], 'title' => (string) $gateway['title'], 'type' => (string) $gateway['type']];

            $palette->forGateway('tl_nc_language', (int) $message['gateway']);
            $record['languages'] = [];

            foreach ($connection->fetchAllAssociative('SELECT * FROM tl_nc_language WHERE pid = ? ORDER BY fallback DESC, language, id', [(int) $message['id']]) as $language) {
                [$record['languages'][]] = $this->services->presenter->present('tl_nc_language', $language);
            }

            $messages[] = $record;
        }

        return [
            'messages' => $messages,
            // Forms and modules that send this notification (title null: not visible to the user)
            'used_by' => (new NotificationUsage($connection, $this->services->guard))->find((int) $row['id']),
        ];
    }
}
