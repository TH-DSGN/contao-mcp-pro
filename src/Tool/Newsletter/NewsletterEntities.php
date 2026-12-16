<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Newsletter;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Newsletter channels, newsletters and recipients of contao/newsletter-bundle.
 * Newsletters are never sent through MCP.
 */
final class NewsletterEntities
{
    public const BUNDLE = 'ContaoNewsletterBundle';

    public const PACKAGE = 'contao/newsletter-bundle';

    public static function channel(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_newsletter_channel',
            label: 'newsletter channel',
            module: 'newsletter',
            listTool: 'newsletter_channel_list',
            getTool: 'newsletter_channel_get',
            listColumns: ['title' => 'title', 'sender' => 'sender', 'sender_name' => 'senderName'],
            searchColumns: ['title'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            orderBy: [['title', 'ASC']],
            fieldSchema: [
                'title' => ['type' => 'string', 'description' => 'Channel title (required).'],
                'jumpTo' => ['type' => 'integer', 'description' => 'ID of the page that shows a newsletter online (newsletter reader).'],
                'sender' => ['type' => 'string', 'description' => 'Default sender address.'],
                'senderName' => ['type' => 'string'],
            ],
            counts: ['newsletter_count' => ['table' => 'tl_newsletter'], 'recipient_count' => ['table' => 'tl_newsletter_recipients']],
        );
    }

    public static function newsletter(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_newsletter',
            label: 'newsletter',
            module: 'newsletter',
            listTool: 'newsletter_list',
            getTool: 'newsletter_get',
            listColumns: ['subject' => 'subject', 'alias' => 'alias', 'sent' => 'sent', 'date' => 'date'],
            searchColumns: ['subject', 'alias'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_newsletter_channel',
            parentArgument: 'channel_id',
            parentLabel: 'newsletter channel',
            parentListTool: 'newsletter_channel_list',
            filters: ['sent' => EntityFilter::boolean('sent', 'Only newsletters that were sent (true) or drafts (false).')],
            orderBy: [['id', 'DESC']],
            fieldSchema: [
                'subject' => ['type' => 'string', 'description' => 'Subject (required).'],
                'alias' => ['type' => 'string', 'description' => 'Generated from the subject if empty.'],
                'preheader' => ['type' => 'string', 'description' => 'Preview text shown by mail clients.'],
                'content' => ['type' => 'string', 'description' => 'HTML content.'],
                'text' => ['type' => 'string', 'description' => 'Plain text content.'],
                'sendText' => ['type' => 'boolean', 'description' => 'Send as plain text only.'],
                'sender' => ['type' => 'string'],
                'senderName' => ['type' => 'string'],
            ],
            plural: 'newsletters',
        );
    }

    public static function recipient(): EntityDefinition
    {
        return new EntityDefinition(
            table: 'tl_newsletter_recipients',
            label: 'newsletter recipient',
            module: 'newsletter',
            listTool: 'newsletter_recipient_list',
            getTool: 'newsletter_recipient_get',
            listColumns: ['email' => 'email', 'active' => 'active', 'added_on' => 'addedOn'],
            searchColumns: ['email'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: 'tl_newsletter_channel',
            parentArgument: 'channel_id',
            parentLabel: 'newsletter channel',
            parentListTool: 'newsletter_channel_list',
            filters: ['active' => EntityFilter::boolean('active', 'Only active (confirmed) recipients.')],
            orderBy: [['email', 'ASC']],
            fieldSchema: [
                'email' => ['type' => 'string', 'description' => 'E-mail address (required, unique per channel).'],
                'active' => ['type' => 'boolean', 'description' => 'Active recipient. Only activate people who confirmed the subscription (double opt-in).'],
            ],
        );
    }
}
