<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\Database;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Rsce\RsceConfig;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * RockSolid Custom Elements with the element type of tests/Fixtures/rsce (the CI
 * copies it to templates/); administrator and an editor with and without the
 * rsce_data field permission.
 */
final class RsceSmokeSection implements SmokeSectionInterface
{
    private const TYPE = 'rsce_mcp_smoke';

    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
    ) {
    }

    public function getName(): string
    {
        return 'custom elements';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(RsceConfig::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('rsce_type_list', [])), 'rsce_type_list without RSCE returns extension_not_available');

            return;
        }

        $list = $runner->call('rsce_type_list', []);

        if (!\in_array(self::TYPE, array_column($list->data['items'] ?? [], 'type'), true)) {
            $runner->assert(!$list->isError, 'rsce_type_list works (test element type not installed, data tests skipped)');

            return;
        }

        $f = $this->fixtures;
        $root = null;

        try {
            $root = $f->page(0, 'root', 'RSCE root', ['dns' => 'mcp-rsce-'.$f->suffix.'.invalid', 'language' => 'en', 'fallback' => 1, 'published' => 0]);
            $page = $f->page($root, 'regular', 'RSCE page');
            $article = $f->insert('tl_article', ['pid' => $page, 'sorting' => 128, 'tstamp' => time(), 'title' => 'RSCE article', 'alias' => 'mcp-rsce-'.$f->suffix.'-a', 'inColumn' => 'main']);

            // Before any tool call: page permissions are cached per request
            $editor = $f->editor('rsce', $page, ['page', 'article'], allowedFields: ['tl_content::type', 'tl_content::headline'], elements: [self::TYPE], cud: ['tl_content::create', 'tl_content::update']);
            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));
            $noTypes = $f->editor('rscenotypes', $page, ['page', 'article'], ownsPage: false, elements: ['text']);
            $noTypesRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($noTypes, 'smoke_test'));

            $type = $runner->call('rsce_type_get', ['type' => self::TYPE]);

            $runner->assert(!$type->isError && ['title', 'text', 'variant', 'theme', 'page', 'files', 'items'] === array_column($type->data['fields'] ?? [], 'name') && ['light', 'dark'] === array_keys($type->data['fields'][2]['options'] ?? []), 'rsce_type_get describes the fields and options');
            $runner->assert(['headline', 'caption', 'playerSRC'] === ($type->data['standard_fields'] ?? null), 'rsce_type_get lists the fields of the element itself, including "standardField" fields');
            $runner->assert('not_found' === $this->error($runner->call('rsce_type_get', ['type' => 'rsce_does_not_exist'])), 'rsce_type_get of an unknown type returns not_found');

            $empty = $runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => self::TYPE]]);
            $emptyId = (int) ($empty->data['id'] ?? 0);

            $runner->assert(!$empty->isError && ['items' => []] === $this->data($emptyId), 'content_create without data creates an empty element');
            $runner->assert('validation_failed' === $this->error($runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'player'], 'dry_run' => true])), 'an optional file of a custom element stays mandatory for other element types');

            $data = ['title' => 'Hello', 'text' => '<p>Text</p><script>alert(1)</script>', 'variant' => 'dark', 'theme' => 0, 'page' => $page, 'items' => [['text' => 'One', 'highlight' => true], ['text' => 'Two']]];
            $created = $runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => self::TYPE, 'headline' => 'Smoke', 'rsce_data' => $data]]);
            $id = (int) ($created->data['id'] ?? 0);
            $stored = $this->data($id);

            $runner->assert(!$created->isError && 'Hello' === ($stored['title'] ?? null) && (string) $page === ($stored['page'] ?? null) && [['text' => 'One', 'highlight' => '1'], ['text' => 'Two']] === ($stored['items'] ?? null), 'content_create stores the data like the back end');
            $runner->assert('0' === ($stored['theme'] ?? null), 'content_create accepts the option "0"');
            $runner->assert(!str_contains((string) ($stored['text'] ?? ''), '<script'), 'content_create sanitizes HTML in the data');

            $paths = [];
            $uuids = [];

            foreach (['a.webm', 'b.mp4'] as $name) {
                $paths[] = $path = 'files/mcp-rsce-'.$f->suffix.'-'.$name;

                $uuid = Database::getInstance()->getUuid();
                $uuids[] = StringUtil::binToUuid($uuid);

                $f->insert('tl_files', ['uuid' => $uuid, 'tstamp' => time(), 'type' => 'file', 'path' => $path, 'name' => basename($path), 'extension' => pathinfo($path, PATHINFO_EXTENSION), 'hash' => md5($path)]);
            }

            $multiple = ['files' => $paths, 'items' => [['text' => 'One', 'pages' => [$root, $page]]]] + $data;
            $expected = [serialize($uuids), serialize([(string) $root, (string) $page])];
            $saved = $runner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => $multiple]]);
            $stored = $this->data($id);

            $runner->assert(!$saved->isError && $expected === [$stored['files'] ?? null, $stored['items'][0]['pages'] ?? null], 'several files and pages are stored serialized like in the back end');

            $read = $runner->call('content_get', ['id' => $id])->data['rsce_data'] ?? [];

            $runner->assert($uuids === ($read['files'] ?? null) && !$runner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => $read]])->isError && $stored === $this->data($id), 'the data of content_get can be written back unchanged');
            $runner->assert(!$runner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => $stored]])->isError && $stored === $this->data($id), 'the serialized form is accepted as input');

            $caption = $runner->call('content_update', ['id' => $id, 'fields' => ['caption' => 'Smoke caption']]);
            $get = $runner->call('content_get', ['id' => $id]);

            $runner->assert(!$caption->isError && 'Smoke caption' === ($get->data['caption'] ?? null), 'a "standardField" field is written and read like an element field');
            $runner->assert(str_contains((string) ($this->error($runner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => $data + ['caption' => 'x']], 'dry_run' => true])) ?? ''), 'validation_failed'), 'a "standardField" field inside rsce_data is rejected');

            $runner->assert(!$get->isError && 'Hello' === ($get->data['rsce_data']['title'] ?? null) && \in_array('rsce_data', $get->data['_untrusted_fields'] ?? [], true), 'content_get returns the data as an object, marked as untrusted');

            $runner->assert(!$runner->call('content_update', ['id' => $id, 'fields' => ['headline' => 'Other']])->isError && 'Hello' === ($this->data($id)['title'] ?? null), 'content_update of other fields keeps the data');

            $invalid = $runner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => ['variant' => 'blue', 'unknown' => 1, 'items' => [['text' => 'a'], ['text' => 'b'], ['text' => 'c'], ['text' => 'd']]]]]);
            $message = (string) ($invalid->data['message'] ?? '');

            $runner->assert('validation_failed' === $this->error($invalid) && str_contains($message, 'title: required') && str_contains($message, 'variant') && str_contains($message, 'unknown') && str_contains($message, 'items') && 'Hello' === ($this->data($id)['title'] ?? null), 'content_update reports all invalid values and changes nothing');

            $runner->assert('field_not_allowed' === $this->error($runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'text', 'rsce_data' => ['title' => 'x']], 'dry_run' => true])), 'rsce_data is rejected for other element types');

            $this->securityContext->runAs(
                $editor,
                function () use ($runner, $editorRunner, $id): void {
                    $runner->assert(!$editorRunner->call('rsce_type_get', ['type' => self::TYPE])->isError, 'rsce_type_get works for an editor with the element type');
                    $runner->assert('field_not_allowed' === $this->error($editorRunner->call('content_update', ['id' => $id, 'fields' => ['rsce_data' => ['title' => 'Editor']], 'dry_run' => true])), 'content_update of rsce_data needs the field permission');
                },
            );

            $this->securityContext->runAs(
                $noTypes,
                static function () use ($runner, $noTypesRunner): void {
                    $list = $noTypesRunner->call('rsce_type_list', []);
                    $runner->assert(!$list->isError && !\in_array(self::TYPE, array_column($list->data['items'] ?? [], 'type'), true), 'rsce_type_list hides element types the editor may not use');
                },
            );
        } finally {
            // Elements created by the tools
            if (null !== $root) {
                $f->trackSubtree($root);
            }

            $f->cleanup();
        }
    }

    /**
     * @return array<mixed>|null
     */
    private function data(int $id): array|null
    {
        $json = $this->connection->fetchOne('SELECT rsce_data FROM tl_content WHERE id = ?', [$id]);
        $data = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($data) ? $data : null;
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
