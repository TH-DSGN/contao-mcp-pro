<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Notification\NotificationEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Notification Center: administrator, editor without the Notification Center
 * modules. Without the bundle (e.g. Contao 6.0) the tools must answer with
 * extension_not_available. Nothing is sent.
 */
final class NotificationSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'Notification Center';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(NotificationEntities::BUNDLE)) {
            foreach (['nc_gateway_list', 'nc_mailer_transports_list', 'nc_notification_list', 'nc_tokens_list', 'nc_send_test'] as $tool) {
                $runner->assert('extension_not_available' === $this->error($runner->call($tool, 'nc_send_test' === $tool ? ['notification_id' => 1, 'confirm' => false] : [])), $tool.' without the Notification Center returns extension_not_available');
            }

            return;
        }

        $f = $this->fixtures;
        $title = 'MCP smoke gateway '.$f->suffix;

        try {
            $transports = $runner->call('nc_mailer_transports_list');
            $runner->assert(!$transports->isError && \is_array($transports->data['items'] ?? null) && !str_contains((string) json_encode($transports->data), 'dsn'), 'nc_mailer_transports_list lists transports without DSNs');

            $dry = $runner->call('nc_gateway_create', ['fields' => ['title' => $title, 'type' => 'mailer'], 'dry_run' => true]);
            $runner->assert(!$dry->isError && 0 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_nc_gateway WHERE title = ?', [$title]), 'nc_gateway_create dry run stores nothing');

            $created = $runner->call('nc_gateway_create', ['fields' => ['title' => $title, 'type' => 'mailer']]);
            $id = (int) ($created->data['id'] ?? 0);

            $runner->assert(!$created->isError && $id > 0, 'nc_gateway_create creates a mailer gateway');

            $runner->assert('validation_failed' === $this->error($runner->call('nc_gateway_create', ['fields' => ['title' => $title, 'type' => 'no-such-type'], 'dry_run' => true])), 'nc_gateway_create rejects unknown types');
            $runner->assert('validation_failed' === $this->error($runner->call('nc_gateway_update', ['id' => $id, 'fields' => ['mailerTransport' => 'no-such-transport'], 'dry_run' => true])), 'nc_gateway_update rejects unknown mailer transports');

            $update = $runner->call('nc_gateway_update', ['id' => $id, 'fields' => ['title' => $title.' renamed']]);
            $runner->assert(!$update->isError && $title.' renamed' === $this->connection->fetchOne('SELECT title FROM tl_nc_gateway WHERE id = ?', [$id]), 'nc_gateway_update renames the gateway');

            $list = $runner->call('nc_gateway_list', ['q' => $title]);
            $runner->assert(!$list->isError && \in_array($id, array_column($list->data['items'] ?? [], 'id'), true), 'nc_gateway_list finds the gateway');

            $get = $runner->call('nc_gateway_get', ['id' => $id]);
            $runner->assert(!$get->isError && 'mailer' === ($get->data['type'] ?? null), 'nc_gateway_get returns the gateway');

            $this->notifications($runner, $id, $title);

            $writer = $f->editor('ncwriter', $f->page(0, 'root', 'NC writer root'), ['nc_notifications']);
            $writerRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($writer, 'smoke_test'));

            $this->securityContext->runAs(
                $writer,
                function () use ($runner, $writerRunner): void {
                    $runner->assert(!$writerRunner->call('nc_notification_list')->isError, 'nc_notification_list with the notifications module is allowed');
                    $runner->assert(!$writerRunner->call('nc_tokens_list')->isError, 'nc_tokens_list with the notifications module is allowed');
                    $runner->assert('permission_denied' === $this->error($writerRunner->call('nc_gateway_list')), 'nc_gateway_list with only the notifications module is denied');
                },
            );

            $editor = $f->editor('noncenter', $f->page(0, 'root', 'NC root'), ['page']);
            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                function () use ($runner, $editorRunner): void {
                    $runner->assert('permission_denied' === $this->error($editorRunner->call('nc_gateway_list')), 'nc_gateway_list without the gateways module is denied');
                    $runner->assert('permission_denied' === $this->error($editorRunner->call('nc_mailer_transports_list')), 'nc_mailer_transports_list without the gateways module is denied');
                    $runner->assert('permission_denied' === $this->error($editorRunner->call('nc_notification_list')), 'nc_notification_list without the notifications module is denied');
                    $runner->assert('permission_denied' === $this->error($editorRunner->call('nc_tokens_list')), 'nc_tokens_list without the notifications module is denied');
                    $runner->assert('permission_denied' === $this->error($editorRunner->call('nc_send_test', ['notification_id' => 1, 'confirm' => true])), 'nc_send_test without the notifications module is denied');
                },
            );
        } finally {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_nc_notification WHERE title LIKE ?', [$title.'%']) as $notification) {
                foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_nc_message WHERE pid = ?', [(int) $notification]) as $message) {
                    $this->connection->delete('tl_nc_language', ['pid' => (int) $message]);
                }

                $this->connection->delete('tl_nc_message', ['pid' => (int) $notification]);
                $this->connection->delete('tl_nc_notification', ['id' => (int) $notification]);
            }

            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_nc_gateway WHERE title LIKE ?', [$title.'%']) as $id) {
                $this->connection->delete('tl_version', ['fromTable' => 'tl_nc_gateway', 'pid' => (int) $id]);
                $this->connection->delete('tl_nc_gateway', ['id' => (int) $id]);
            }

            $f->cleanup();
        }
    }

    private function notifications(SmokeRunner $runner, int $gateway, string $title): void
    {
        $types = $runner->call('nc_tokens_list');
        $runner->assert(!$types->isError && \in_array('core_form', (array) ($types->data['types'] ?? []), true), 'nc_tokens_list lists the notification types');

        $tokens = $runner->call('nc_tokens_list', ['type' => 'core_form']);
        $names = array_column((array) ($tokens->data['tokens'] ?? []), 'name');

        $runner->assert(!$tokens->isError && \in_array('form_*', $names, true) && \in_array('raw_data', $names, true), 'nc_tokens_list lists the form tokens');
        $runner->assert('validation_failed' === $this->error($runner->call('nc_tokens_list', ['type' => 'no-such-type'])), 'nc_tokens_list rejects unknown types');

        $created = $runner->call('nc_notification_create', ['fields' => ['title' => $title.' notification', 'type' => 'core_form']]);
        $notification = (int) ($created->data['id'] ?? 0);
        $runner->assert(!$created->isError && $notification > 0, 'nc_notification_create creates a form notification');

        if ($notification <= 0) {
            return;
        }

        $message = $runner->call('nc_message_create', ['notification_id' => $notification, 'fields' => ['title' => 'Admin', 'gateway' => $gateway, 'published' => true, 'email_priority' => 2]]);
        $messageId = (int) ($message->data['id'] ?? 0);

        $runner->assert(!$message->isError && $messageId > 0, 'nc_message_create accepts the mailer fields of the gateway');

        $runner->assert('validation_failed' === $this->error($runner->call('nc_message_create', ['notification_id' => $notification, 'fields' => ['title' => 'X', 'gateway' => 999999], 'dry_run' => true])), 'nc_message_create rejects unknown gateways');

        $language = ['recipients' => '##admin_email##', 'email_subject' => 'Request from ##form_name##', 'email_mode' => 'textOnly', 'email_text' => '##raw_data##'];
        $first = $runner->call('nc_language_upsert', ['message_id' => $messageId, 'language' => 'de', 'fields' => [...$language, 'fallback' => true]]);
        $runner->assert(!$first->isError && 'create' === ($first->data['action'] ?? null), 'nc_language_upsert creates a missing language');

        $second = $runner->call('nc_language_upsert', ['message_id' => $messageId, 'language' => 'de', 'fields' => ['email_subject' => 'Changed']]);

        $runner->assert(!$second->isError && 'update' === ($second->data['action'] ?? null) && 1 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_nc_language WHERE pid = ?', [$messageId]), 'nc_language_upsert updates an existing language');

        $runner->assert('validation_failed' === $this->error($runner->call('nc_language_upsert', ['message_id' => $messageId, 'language' => 'en', 'fields' => [...$language, 'email_mode' => 'textAndHtml'], 'dry_run' => true])), 'nc_language_upsert requires the HTML body for textAndHtml');

        $get = $runner->call('nc_notification_get', ['id' => $notification]);
        $languages = $get->data['messages'][0]['languages'] ?? [];
        $runner->assert(!$get->isError && 'Changed' === ($languages[0]['email_subject'] ?? null) && 'mailer' === ($get->data['messages'][0]['gateway']['type'] ?? null), 'nc_notification_get returns messages with gateway and languages');

        // The smoke test never sends: only the refusals are checked
        $runner->assert('validation_failed' === $this->error($runner->call('nc_send_test', ['notification_id' => $notification, 'confirm' => false])), 'nc_send_test without confirm: true sends nothing');

        $form = $this->fixtures->insert('tl_form', ['tstamp' => time(), 'title' => $title.' form', 'nc_notification' => $notification]);
        $usedBy = $runner->call('nc_notification_get', ['id' => $notification]);
        $runner->assert(!$usedBy->isError && [['type' => 'form', 'id' => $form, 'title' => $title.' form', 'field' => 'nc_notification']] === ($usedBy->data['used_by'] ?? null) && \in_array('used_by', $usedBy->data['_untrusted_fields'] ?? [], true), 'nc_notification_get lists the forms that use the notification');

        $blocked = $runner->call('nc_notification_delete', ['id' => $notification, 'dry_run' => true]);
        $runner->assert('blocked_by_usage' === $this->error($blocked) && str_contains((string) ($blocked->data['message'] ?? ''), $title.' form') && str_contains((string) ($blocked->data['hint'] ?? ''), 'ask'), 'nc_notification_delete refuses notifications that a form uses and names the form');
        $this->connection->update('tl_form', ['nc_notification' => 0], ['id' => $form]);

        $deleted = $runner->call('nc_notification_delete', ['id' => $notification]);
        $runner->assert(!$deleted->isError && 0 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_nc_language WHERE pid = ?', [$messageId]), 'nc_notification_delete removes messages and languages');
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
