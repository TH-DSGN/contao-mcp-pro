<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Lead\LeadEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Leads (read only): administrator, editor with one of two forms, editor without
 * the leads module. Without the bundle the tools answer extension_not_available.
 */
final class LeadSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'leads';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(LeadEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('lead_list')), 'lead_list without terminal42/contao-leads returns extension_not_available');

            return;
        }

        $f = $this->fixtures;

        try {
            $forms = [
                $f->insert('tl_form', ['tstamp' => time(), 'title' => 'MCP smoke leads own '.$f->suffix, 'leadEnabled' => '1']),
                $f->insert('tl_form', ['tstamp' => time(), 'title' => 'MCP smoke leads foreign '.$f->suffix, 'leadEnabled' => '1']),
            ];

            $leads = [];

            foreach ($forms as $i => $form) {
                $field = $f->insert('tl_form_field', ['pid' => $form, 'tstamp' => time(), 'type' => 'text', 'name' => 'message', 'label' => 'Message', 'leadStore' => '1']);
                $leads[$i] = $f->insert('tl_lead', ['tstamp' => time(), 'main_id' => $form, 'form_id' => $form, 'language' => 'en', 'created' => time(), 'member_id' => 0]);
                $f->insert('tl_lead_data', ['pid' => $leads[$i], 'tstamp' => time(), 'sorting' => 128, 'main_id' => $field, 'field_id' => $field, 'name' => 'message', 'value' => 'smoke-'.$f->suffix.'-'.$i, 'label' => 'smoke-'.$f->suffix.'-'.$i]);
            }

            $list = $runner->call('lead_list', ['filters' => ['form_id' => $forms[0]]]);
            $runner->assert(!$list->isError && [$leads[0]] === array_column($list->data['items'] ?? [], 'id'), 'lead_list filters by form');

            $search = $runner->call('lead_list', ['filters' => ['contains' => 'smoke-'.$f->suffix.'-1']]);
            $runner->assert(!$search->isError && [$leads[1]] === array_column($search->data['items'] ?? [], 'id'), 'lead_list finds submissions by value');

            $get = $runner->call('lead_get', ['id' => $leads[0]]);

            $runner->assert(!$get->isError && 'smoke-'.$f->suffix.'-0' === ($get->data['data'][0]['value'] ?? null) && 'Message' === ($get->data['data'][0]['label'] ?? null), 'lead_get returns the values with field labels');
            $runner->assert(\in_array('data', (array) ($get->data['_untrusted_fields'] ?? []), true), 'lead_get marks the values as untrusted');

            $page = $f->page(0, 'root', 'Leads root');
            $editor = $f->editor('leads', $page, ['lead', 'form'], groupFields: ['forms' => serialize([$forms[0]])]);
            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                function () use ($runner, $editorRunner, $leads, $f): void {
                    $list = $editorRunner->call('lead_list', ['filters' => ['contains' => 'smoke-'.$f->suffix]]);

                    $runner->assert(!$list->isError && [$leads[0]] === array_column($list->data['items'] ?? [], 'id'), 'lead_list shows the editor only submissions of allowed forms');
                    $runner->assert(!$editorRunner->call('lead_get', ['id' => $leads[0]])->isError, 'lead_get of an allowed form works for the editor');
                    $runner->assert('not_found' === $this->error($editorRunner->call('lead_get', ['id' => $leads[1]])), 'lead_get of another form is hidden from the editor');
                },
            );

            $other = $f->editor('noleads', $page, ['page'], ownsPage: false);
            $otherRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($other, 'smoke_test'));

            $this->securityContext->runAs(
                $other,
                function () use ($runner, $otherRunner): void {
                    $runner->assert('permission_denied' === $this->error($otherRunner->call('lead_list')), 'lead_list without the leads module is denied');
                },
            );
        } finally {
            $f->cleanup();
        }
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
