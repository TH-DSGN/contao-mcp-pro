<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Form;

use Contao\FormCaptcha;
use Contao\StringUtil;
use Contao\System;
use Contao\UploadableWidgetInterface;
use Contao\Widget;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Validates sample input with the front end form widgets and reports what a real
 * submission would do. Sends, stores and redirects nothing: form hooks
 * (processFormData, prepareFormData, storeFormData) are never called.
 */
final class FormTestTool extends AbstractEntityTool
{
    private const NOT_VALIDATED = ['explanation', 'html', 'fieldsetStart', 'fieldsetStop', 'submit'];

    public function __construct(
        EntityServices $services,
        private readonly RequestStack $requestStack,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'form_test';
    }

    public function getDescription(): string
    {
        return 'Tests a form (tl_form) with sample input: validates every field like the front end (mandatory fields, rgxp, lengths, options) and shows what a real submission would do (e-mail, Notification Center notification with its form_* tokens, storing, redirect). Nothing is sent, stored or redirected; uploads and captchas are not tested, extension hooks are not run. Use after form_create/form_field_create or before changing a form.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the form (see form_list).'],
                'values' => [
                    'type' => 'object',
                    'additionalProperties' => ['anyOf' => [['type' => 'string'], ['type' => 'array', 'items' => ['type' => 'string']]]],
                    'description' => 'Sample input by field name, e.g. {"email": "a@example.com"}; lists for checkboxes and multiple selects. Omitted fields count as empty.',
                ],
            ],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Test form', true);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $this->services->guard->loadDca('tl_form_field');

        $form = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $values = \is_array($arguments['values'] ?? null) ? $arguments['values'] : [];
        $fields = $this->services->connection->fetchAllAssociative("SELECT * FROM tl_form_field WHERE pid = ? AND invisible = '' ORDER BY sorting, id", [(int) $form['id']]);

        System::loadLanguageFile('default');

        $results = [];
        $submitted = [];
        $labels = [];
        $valid = true;

        $request = $this->frontendRequest($values);
        $this->requestStack->push($request);

        try {
            foreach ($fields as $field) {
                $type = (string) $field['type'];
                $name = (string) $field['name'];
                $result = ['id' => (int) $field['id'], 'type' => $type, 'name' => $name, 'label' => self::text($field['label'])];
                $class = $GLOBALS['TL_FFL'][$type] ?? null;

                if (\in_array($type, self::NOT_VALIDATED, true)) {
                    continue;
                }

                if (!\is_string($class) || !class_exists($class)) {
                    $results[] = [...$result, 'status' => 'skipped', 'reason' => 'Unknown field type.'];
                    continue;
                }

                if (is_a($class, FormCaptcha::class, true) || is_a($class, UploadableWidgetInterface::class, true)) {
                    $results[] = [...$result, 'status' => 'skipped', 'reason' => 'Captchas and uploads cannot be tested.'];
                    continue;
                }

                $data = $field;
                $data['decodeEntities'] = true;
                $data['allowHtml'] = (bool) $form['allowTags'];

                /** @var Widget $widget */
                $widget = new $class($data);
                $widget->required = (bool) $field['mandatory'];
                $widget->validate();

                if ($widget->hasErrors()) {
                    $valid = false;
                    $results[] = [...$result, 'status' => 'error', 'errors' => array_values(array_map(self::text(...), $widget->getErrors()))];
                    continue;
                }

                if ($widget->submitInput() && '' !== $name) {
                    $submitted[$name] = $widget->value;

                    if ('' !== $result['label']) {
                        $labels[$name] = $result['label'];
                    }
                }

                $results[] = [...$result, 'status' => 'ok', 'value' => $widget->value];
            }
        } finally {
            $this->requestStack->pop();
        }

        $known = array_filter(array_column($fields, 'name'));
        $unknown = array_values(array_diff(array_map('strval', array_keys($values)), $known));

        return [
            'form' => ['id' => (int) $form['id'], 'title' => (string) $form['title']],
            'valid' => $valid,
            'fields' => $results,
            'unknown_values' => $unknown,
            'submitted' => $submitted,
            'tokens' => $valid ? $this->tokens($submitted, $labels) : null,
            'on_submit' => $this->onSubmit($form),
            'sent' => false,
            'note' => 'Simulation only: nothing was sent, stored or redirected.',
            '_untrusted_fields' => ['form', 'fields', 'submitted', 'tokens', 'on_submit', 'unknown_values'],
        ];
    }

    protected function createDefinition(): EntityDefinition
    {
        return FormEntities::form();
    }

    private static function text(mixed $value): string
    {
        $decoded = StringUtil::decodeEntities(\is_scalar($value) ? (string) $value : '');

        return \is_string($decoded) ? $decoded : '';
    }

    /**
     * @param array<mixed> $values
     */
    private function frontendRequest(array $values): Request
    {
        $current = $this->requestStack->getCurrentRequest();
        $post = [];

        foreach ($values as $name => $value) {
            $post[(string) $name] = \is_array($value) ? array_map('strval', array_values($value)) : (string) $value;
        }

        $request = Request::create(null !== $current ? $current->getSchemeAndHttpHost().'/' : '/', 'POST', $post);
        $request->attributes->set('_scope', 'frontend');
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }

    /**
     * Tokens like the Notification Center builds them (form_*, formlabel_*, raw_data,
     * html_data); formconfig_* and file_* are left out.
     *
     * @param array<string, mixed>  $submitted
     * @param array<string, string> $labels
     *
     * @return array<string, mixed>
     */
    private function tokens(array $submitted, array $labels): array
    {
        $tokens = [];
        $raw = [];
        $filled = [];

        foreach ($submitted as $name => $value) {
            $label = $labels[$name] ?? ucfirst($name);
            $text = \is_array($value) ? implode(', ', array_map(static fn (mixed $v): string => \is_scalar($v) ? (string) $v : '', $value)) : (\is_scalar($value) ? (string) $value : '');

            $tokens['formlabel_'.$name] = $label;
            $tokens['form_'.$name] = $value;

            $raw[] = $label.': '.$text;

            if ('' !== $text) {
                $filled[] = $label.': '.$text;
            }
        }

        $tokens['raw_data'] = implode("\n", $raw);
        $tokens['raw_data_filled'] = implode("\n", $filled);
        $tokens['html_data'] = implode('<br>', $raw);
        $tokens['html_data_filled'] = implode('<br>', $filled);

        return $tokens;
    }

    /**
     * @param array<string, mixed> $form
     *
     * @return array<string, mixed>
     */
    private function onSubmit(array $form): array
    {
        $notification = null;
        $id = (int) ($form['nc_notification'] ?? 0);

        if ($id > 0) {
            $connection = $this->services->connection;
            $installed = $connection->createSchemaManager()->tablesExist(['tl_nc_notification']);

            $title = $installed ? $connection->fetchOne('SELECT title FROM tl_nc_notification WHERE id = ?', [$id]) : false;

            $notification = [
                'id' => $id,
                'title' => false === $title ? null : (string) $title,
                'published_messages' => $installed ? (int) $connection->fetchOne('SELECT COUNT(*) FROM tl_nc_message WHERE pid = ? AND published = 1', [$id]) : 0,
                'test' => 'To receive it at the test address, call nc_send_test with this notification_id and the tokens above (needs confirm: true).',
            ];
        }

        $jumpTo = (int) ($form['jumpTo'] ?? 0);

        return [
            'email' => $form['sendViaEmail'] ? ['recipient' => (string) $form['recipient'], 'subject' => (string) $form['subject'], 'format' => (string) $form['format']] : null,
            'notification' => $notification,
            'store' => $form['storeValues'] && '' !== (string) $form['targetTable'] ? ['table' => (string) $form['targetTable']] : null,
            'redirect_page_id' => $jumpTo > 0 ? $jumpTo : null,
            'confirmation' => $jumpTo > 0 ? null : (string) ($form['confirmation'] ?? ''),
        ];
    }
}
