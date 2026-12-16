<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Gateways, notifications, messages and languages of
 * terminal42/notification_center 2.x. Nothing is sent through these tools; only
 * nc_send_test sends, to the test address of the MCP configuration.
 */
final class NotificationEntities
{
    public const BUNDLE = 'Terminal42NotificationCenterBundle';

    public const PACKAGE = 'terminal42/notification_center';

    public static function gateway(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_nc_gateway',
            label: 'Notification Center gateway',
            module: 'nc_gateways',
            listTool: 'nc_gateway_list',
            getTool: 'nc_gateway_get',
            listColumns: ['title' => 'title', 'type' => 'type', 'mailer_transport' => 'mailerTransport'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            orderBy: [['type', 'ASC'], ['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Gateway title (required).'],
                'type' => ['type' => 'string', 'description' => 'Gateway type (required), usually "mailer" for e-mail.'],
                'mailerTransport' => ['type' => 'string', 'description' => 'For type "mailer": name of a mailer transport from nc_mailer_transports_list; empty for the default transport.'],
            ],
            plural: 'Notification Center gateways',
        );
    }

    public static function notification(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_nc_notification',
            label: 'notification',
            module: 'nc_notifications',
            listTool: 'nc_notification_list',
            getTool: 'nc_notification_get',
            listColumns: ['title' => 'title', 'type' => 'type'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: ['type' => EntityFilter::equals('type', ['type' => 'string', 'description' => 'Only notifications of this type, e.g. "core_form" (see nc_tokens_list).'])],
            orderBy: [['type', 'ASC'], ['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Title (required).'],
                'type' => ['type' => 'string', 'description' => 'Notification type (required), e.g. "core_form" for forms. nc_tokens_list lists the types and their tokens.'],
            ],
            counts: ['message_count' => ['table' => 'tl_nc_message']],
            plural: 'notifications',
        );
    }

    public static function message(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_nc_message',
            label: 'message',
            module: 'nc_notifications',
            listTool: 'nc_notification_get',
            getTool: 'nc_notification_get',
            listColumns: ['title' => 'title', 'gateway' => 'gateway', 'published' => 'published'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_nc_notification',
            parentArgument: 'notification_id',
            parentLabel: 'notification',
            parentListTool: 'nc_notification_list',
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Title (required).'],
                'gateway' => ['type' => 'integer', 'description' => 'Gateway ID from nc_gateway_list (required).'],
                'published' => ['type' => 'boolean', 'description' => 'Only published messages are sent.'],
                'email_priority' => ['type' => 'integer', 'enum' => [1, 2, 3, 4, 5], 'description' => 'Mailer gateways: priority, 1 = highest, 3 = normal.'],
                'email_template' => ['type' => 'string', 'description' => 'Mailer gateways: e-mail template (mail_*), default "mail_default".'],
                'start' => ['type' => 'string', 'description' => 'Send only from this date (YYYY-MM-DD HH:MM).'],
                'stop' => ['type' => 'string', 'description' => 'Send only until this date (YYYY-MM-DD HH:MM).'],
            ],
            sortable: true,
            plural: 'messages',
        );
    }

    public static function language(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_nc_language',
            label: 'message language',
            module: 'nc_notifications',
            listTool: 'nc_notification_get',
            getTool: 'nc_notification_get',
            listColumns: ['language' => 'language', 'fallback' => 'fallback'],
            searchColumns: ['email_subject'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_nc_message',
            parentArgument: 'message_id',
            parentLabel: 'message',
            parentListTool: 'nc_notification_get',
            fieldSchema: [
                'fallback' => ['type' => 'boolean', 'description' => 'Use this language when no language of the visitor matches (one fallback per message).'],
                'recipients' => ['type' => 'string', 'description' => 'Recipients (required for e-mail), comma separated; tokens allowed, e.g. "##admin_email##" or "##form_email##".'],
                'email_sender_name' => ['type' => 'string', 'description' => 'Sender name; tokens allowed.'],
                'email_sender_address' => ['type' => 'string', 'description' => 'Sender address; empty = the address of the website or transport.'],
                'email_recipient_cc' => ['type' => 'string', 'description' => 'CC recipients, comma separated.'],
                'email_recipient_bcc' => ['type' => 'string', 'description' => 'BCC recipients, comma separated.'],
                'email_replyTo' => ['type' => 'string', 'description' => 'Reply-To address, e.g. "##form_email##".'],
                'email_subject' => ['type' => 'string', 'description' => 'Subject (required for e-mail); tokens allowed.'],
                'email_mode' => ['type' => 'string', 'enum' => ['textOnly', 'htmlAndAutoText', 'textAndHtml'], 'description' => 'Which bodies the e-mail has: textOnly (email_text), htmlAndAutoText (email_html), textAndHtml (both).'],
                'email_text' => ['type' => 'string', 'description' => 'Plain text body; tokens allowed, e.g. "##raw_data##".'],
                'email_html' => ['type' => 'string', 'description' => 'HTML body; tokens allowed, e.g. "##html_data##".'],
                'attachments' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Files attached to every e-mail (paths or UUIDs from files_list).'],
                'attachment_tokens' => ['type' => 'string', 'description' => 'Tokens that hold uploaded files, e.g. "##form_upload##".'],
            ],
            plural: 'message languages',
        );
    }
}
