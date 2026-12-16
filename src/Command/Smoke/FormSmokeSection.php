<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Forms and form fields: administrator (CRUD, duplicate, sort, test), editor with
 * one form and a few field types, user without the form module.
 */
final class FormSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
    ) {
    }

    public function getName(): string
    {
        return 'forms';
    }

    public function run(SmokeRunner $runner): void
    {
        $f = $this->fixtures;
        $title = 'MCP smoke %s '.$f->suffix;

        try {
            $own = $f->insert('tl_form', ['tstamp' => time(), 'title' => \sprintf($title, 'own'), 'alias' => 'mcp-smoke-own-'.$f->suffix]);
            $foreign = $f->insert('tl_form', ['tstamp' => time(), 'title' => \sprintf($title, 'foreign'), 'alias' => 'mcp-smoke-foreign-'.$f->suffix]);

            $this->administrator($runner, \sprintf($title, 'admin'));
            $this->editor($runner, $own, $foreign);
        } finally {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_form WHERE title LIKE ?', [\sprintf($title, '%').'%']) as $form) {
                $this->connection->executeStatement("DELETE FROM tl_version WHERE fromTable = 'tl_form_field' AND pid IN (SELECT id FROM tl_form_field WHERE pid = ?)", [(int) $form]);
                $this->connection->delete('tl_form_field', ['pid' => (int) $form]);
                $this->connection->delete('tl_version', ['fromTable' => 'tl_form', 'pid' => (int) $form]);
                $this->connection->delete('tl_form', ['id' => (int) $form]);
            }

            $f->cleanup();
        }
    }

    private function administrator(SmokeRunner $runner, string $title): void
    {
        $f = $this->fixtures;

        $created = $runner->call('form_create', ['fields' => ['title' => $title, 'confirmation' => '<p>Thanks</p>']]);
        $form = (int) ($created->data['id'] ?? 0);
        $runner->assert(!$created->isError && $form > 0, 'form_create creates a form');

        if ($form < 1) {
            return;
        }

        $name = $runner->call('form_field_create', ['form_id' => $form, 'fields' => ['type' => 'text', 'name' => 'name', 'label' => 'Name', 'mandatory' => true]]);
        $email = $runner->call('form_field_create', ['form_id' => $form, 'fields' => ['type' => 'text', 'name' => 'email', 'label' => 'E-mail', 'mandatory' => true, 'rgxp' => 'email']]);
        $topic = $runner->call('form_field_create', ['form_id' => $form, 'fields' => ['type' => 'select', 'name' => 'topic', 'label' => 'Topic', 'options' => [['value' => 'web', 'label' => 'Website'], ['value' => 'seo', 'label' => 'SEO']]]]);
        $submit = $runner->call('form_field_create', ['form_id' => $form, 'fields' => ['type' => 'submit', 'slabel' => 'Send']]);
        $intro = $runner->call('form_field_create', ['form_id' => $form, 'position' => 'first', 'fields' => ['type' => 'explanation', 'text' => '<p>Write to us.</p>']]);
        $ids = array_map(static fn (ToolOutcome $o): int => (int) ($o->data['id'] ?? 0), [$intro, $name, $email, $topic, $submit]);

        $list = $runner->call('form_field_list', ['form_id' => $form]);
        $runner->assert(!$list->isError && $ids === $runner->idsOf($list->data), 'form_field_create adds fields at the requested position');

        $options = $runner->call('form_field_get', ['id' => $ids[3]]);

        $runner->assert('seo' === ($options->data['options'][1]['value'] ?? null), 'form_field_get returns the options as a list');
        $runner->assert('validation_failed' === $this->error($runner->call('form_field_create', ['form_id' => $form, 'fields' => ['type' => 'nonsense', 'name' => 'x']])), 'form_field_create with an unknown type returns validation_failed');

        $before = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_form_field');
        $invalid = $runner->call('form_test', ['id' => $form, 'values' => ['email' => 'no-address', 'topic' => 'other']]);
        $errors = array_column(array_filter($invalid->data['fields'] ?? [], static fn (array $field): bool => 'error' === $field['status']), 'name');
        $runner->assert(!$invalid->isError && false === ($invalid->data['valid'] ?? null) && ['name', 'email', 'topic'] === $errors, 'form_test reports mandatory, rgxp and option errors');

        $valid = $runner->call('form_test', ['id' => $form, 'values' => ['name' => 'Anna', 'email' => 'anna@example.com', 'topic' => 'seo']]);

        $runner->assert(true === ($valid->data['valid'] ?? null) && 'anna@example.com' === ($valid->data['tokens']['form_email'] ?? null) && 'E-mail' === ($valid->data['tokens']['formlabel_email'] ?? null), 'form_test builds the notification tokens');
        $runner->assert($before === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_form_field') && false === ($valid->data['sent'] ?? null), 'form_test changes nothing');

        if ($this->connection->createSchemaManager()->tablesExist(['tl_nc_notification'])) {
            $notification = $f->insert('tl_nc_notification', ['tstamp' => time(), 'title' => 'MCP smoke '.$f->suffix, 'type' => 'core_form']);
            $queue = $this->connection->createSchemaManager()->tablesExist(['tl_nc_queue']) ? (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_nc_queue') : 0;

            $runner->call('form_update', ['id' => $form, 'fields' => ['nc_notification' => $notification]]);
            $test = $runner->call('form_test', ['id' => $form, 'values' => ['name' => 'Anna', 'email' => 'anna@example.com']]);

            $runner->assert($notification === ($test->data['on_submit']['notification']['id'] ?? null), 'form_test names the connected notification');
            $runner->assert($queue === ($this->connection->createSchemaManager()->tablesExist(['tl_nc_queue']) ? (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_nc_queue') : 0), 'form_test does not queue the notification');
        }

        $copy = $runner->call('form_duplicate', ['id' => $form, 'title' => $title.' copy']);
        $copyId = (int) ($copy->data['id'] ?? 0);
        $copyFields = $this->connection->fetchFirstColumn('SELECT name FROM tl_form_field WHERE pid = ? ORDER BY sorting', [$copyId]);

        $runner->assert(!$copy->isError && $copyId !== $form && ['', 'name', 'email', 'topic', ''] === $copyFields, 'form_duplicate copies the form with its fields in order');
        $runner->assert($this->connection->fetchOne('SELECT alias FROM tl_form WHERE id = ?', [$copyId]) !== $this->connection->fetchOne('SELECT alias FROM tl_form WHERE id = ?', [$form]), 'form_duplicate gives the copy its own alias');

        $reversed = array_reverse($ids);
        $sort = $runner->call('form_field_sort', ['form_id' => $form, 'order' => $reversed]);

        $runner->assert(!$sort->isError && $reversed === array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_form_field WHERE pid = ? ORDER BY sorting', [$form])), 'form_field_sort applies the new order');
        $runner->assert('validation_failed' === $this->error($runner->call('form_field_sort', ['form_id' => $form, 'order' => \array_slice($ids, 1)])), 'form_field_sort without every field returns validation_failed');

        $dry = $runner->call('form_delete', ['id' => $form, 'dry_run' => true]);
        $runner->assert(!$dry->isError && 6 === ($dry->data['deleted_count'] ?? null), 'form_delete dry run includes the fields');
    }

    private function editor(SmokeRunner $runner, int $own, int $foreign): void
    {
        $f = $this->fixtures;
        $page = $f->page(0, 'root', 'Form editor root', ['dns' => 'mcp-form-'.$f->suffix.'.invalid', 'published' => 0]);

        $editor = $f->editor(
            'forms',
            $page,
            ['form'],
            allowedFields: ['tl_form_field::type', 'tl_form_field::name', 'tl_form_field::label', 'tl_form_field::mandatory'],
            cud: ['tl_form_field::create', 'tl_form_field::update', 'tl_form_field::delete'],
            groupFields: ['forms' => serialize([$own]), 'fields' => serialize(['text', 'submit'])],
        );

        $without = $f->editor('noforms', $page, ['page'], groupFields: ['forms' => serialize([$own])]);

        $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
        $withoutRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($without, 'smoke_test'));

        $this->securityContext->runAs(
            $editor,
            function () use ($runner, $editorRunner, $own, $foreign): void {
                $forms = $editorRunner->call('form_list', ['q' => 'MCP smoke']);

                $runner->assert(!$forms->isError && [$own] === $runner->idsOf($forms->data), 'form_list (editor) shows only the allowed forms');
                $runner->assert('not_found' === $this->error($editorRunner->call('form_get', ['id' => $foreign])), 'form_get (editor) of a foreign form returns not_found');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('form_create', ['fields' => ['title' => 'x']])), 'form_create (editor) without permission is denied');
                $runner->assert('permission_denied' === $this->error($editorRunner->call('form_duplicate', ['id' => $own, 'dry_run' => true])), 'form_duplicate (editor) without permission to create forms is denied');

                $field = $editorRunner->call('form_field_create', ['form_id' => $own, 'fields' => ['type' => 'text', 'name' => 'city', 'label' => 'City']]);

                $runner->assert(!$field->isError, 'form_field_create (editor) works with an allowed field type');
                $runner->assert(\in_array($this->error($editorRunner->call('form_field_create', ['form_id' => $own, 'fields' => ['type' => 'textarea', 'name' => 'x', 'label' => 'x']])), ['permission_denied', 'validation_failed'], true), 'form_field_create (editor) with a field type without permission is rejected');
                $runner->assert('not_found' === $this->error($editorRunner->call('form_field_create', ['form_id' => $foreign, 'fields' => ['type' => 'text', 'name' => 'x', 'label' => 'x']])), 'form_field_create (editor) in a foreign form returns not_found');
                $runner->assert('field_not_allowed' === $this->error($editorRunner->call('form_field_update', ['id' => (int) ($field->data['id'] ?? 0), 'fields' => ['placeholder' => 'x']])), 'form_field_update (editor) of a field without permission returns field_not_allowed');
                $runner->assert(true === ($editorRunner->call('form_test', ['id' => $own, 'values' => ['city' => 'Berlin']])->data['valid'] ?? null), 'form_test (editor) works for an allowed form');
                $runner->assert('not_found' === $this->error($editorRunner->call('form_test', ['id' => $foreign])), 'form_test (editor) of a foreign form returns not_found');
            },
        );

        $this->securityContext->runAs(
            $without,
            function () use ($runner, $withoutRunner, $own): void {
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('form_list')), 'form_list without the form module is denied');
                $runner->assert('permission_denied' === $this->error($withoutRunner->call('form_test', ['id' => $own])), 'form_test without the form module is denied');
            },
        );
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
