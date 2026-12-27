<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class NcTokensListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly NotificationCenterBridge $bridge,
    ) {
    }

    public function getName(): string
    {
        return 'nc_tokens_list';
    }

    public function getDescription(): string
    {
        return 'Lists the notification types of the Notification Center, or for one type (or notification) the simple tokens such as ##form_email## that recipients, subject and texts may use, with the fields they fit (email, text, html, file). Names ending in "_*" stand for a group, e.g. form_* = every form field by name. Use before nc_language_upsert.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'description' => 'Notification type, e.g. "core_form". Omit to list the types.'],
                'notification_id' => ['type' => 'integer', 'description' => 'Alternatively the ID of a notification; its type is used.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List notification tokens', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => NotificationEntities::BUNDLE, 'package' => NotificationEntities::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->extensions->require(NotificationEntities::BUNDLE, NotificationEntities::PACKAGE);
        $this->guard->denyUnlessModule('nc_notifications');

        $type = isset($arguments['type']) ? trim((string) $arguments['type']) : '';

        if ('' === $type && isset($arguments['notification_id'])) {
            $this->guard->loadDca('tl_nc_notification');
            $row = $this->connection->fetchAssociative('SELECT * FROM tl_nc_notification WHERE id = ?', [(int) $arguments['notification_id']]);

            if (false === $row || !$this->guard->canRead('tl_nc_notification', $row)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Notification %d does not exist or is not visible to you.', (int) $arguments['notification_id']), 'Call nc_notification_list to find it.');
            }

            $type = (string) $row['type'];
        }

        $types = $this->bridge->types();

        if ('' === $type) {
            return ['types' => $types];
        }

        if (!\in_array($type, $types, true)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown notification type "%s".', $type), 'Call nc_tokens_list without arguments to see the types.');
        }

        return [
            'type' => $type,
            'tokens' => $this->bridge->tokens($type),
            'usage' => 'Write tokens as ##name##, e.g. ##form_email##. Fields: email = recipients, sender and reply-to; text = subject and text body; html = HTML body; file = attachment tokens.',
        ];
    }
}
