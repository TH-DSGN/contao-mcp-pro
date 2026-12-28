<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Tool\Slider\SliderEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

final class SliderSmokeSection implements SmokeSectionInterface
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
        return 'sliders';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(SliderEntities::BUNDLE)) {
            $runner->assert('extension_not_available' === $this->error($runner->call('slider_list')), 'slider_list without the extension returns extension_not_available');

            return;
        }

        $f = $this->fixtures;
        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $name = 'MCP smoke '.$f->suffix;

        try {
            $dry = $runner->call('slider_create', ['fields' => ['name' => $name, 'type' => 'content'], 'dry_run' => true]);

            $runner->assert(!$dry->isError && [] === $this->ids($name), 'slider_create dry run stores nothing');
            $runner->assert('validation_failed' === $this->error($runner->call('slider_create', ['fields' => ['name' => $name, 'type' => 'image']])), 'slider_create needs pictures for an image slider');

            $slider = $this->id($runner->call('slider_create', ['fields' => ['name' => $name, 'type' => 'content']]));
            $other = $this->id($runner->call('slider_create', ['fields' => ['name' => $name.' other', 'type' => 'content']]));
            $first = $this->id($runner->call('slide_create', ['slider_id' => $slider, 'fields' => ['title' => 'First', 'type' => 'content', 'published' => true]]));
            $second = $this->id($runner->call('slide_create', ['slider_id' => $slider, 'fields' => ['title' => 'Second', 'type' => 'image', 'published' => true]]));

            $runner->assert($slider > 0 && $first > 0 && $second > 0, 'slider_create and slide_create create a slider with slides');

            $runner->assert(!$runner->call('slide_move', ['id' => $second, 'position' => 'first'])->isError && [$second, $first] === $runner->idsOf($runner->call('slide_list', ['slider_id' => $slider])->data), 'slide_move changes the order shown by slide_list');
            $runner->assert(!$runner->call('slide_update', ['id' => $first, 'fields' => ['title' => 'Changed']])->isError && 'Changed' === ($runner->call('slide_get', ['id' => $first])->data['title'] ?? null) && $name === ($runner->call('slide_get', ['id' => $first])->data['slider']['title'] ?? null), 'slide_update changes a slide');

            $text = $this->id($runner->call('content_create', ['parent_table' => 'tl_rocksolid_slide', 'parent_id' => $first, 'fields' => ['type' => 'text', 'text' => '<p>Slide</p>']]));

            $runner->assert($text > 0 && 2 === ($runner->call('slider_get', ['id' => $slider])->data['slide_count'] ?? null), 'content_create adds an element to a slide');
            $runner->assert('validation_failed' === $this->error($runner->call('content_create', ['parent_table' => 'tl_rocksolid_slide', 'parent_id' => $second, 'fields' => ['type' => 'text', 'text' => 'x']])), 'content_create refuses a slide that shows no elements');

            $page = $f->page(0, 'root', 'Slider root', ['dns' => 'mcp-slider-'.$f->suffix.'.invalid', 'published' => 0]);
            $article = $f->insert('tl_article', ['pid' => $page, 'sorting' => 128, 'tstamp' => time(), 'title' => $name]);
            $element = $this->id($runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'rocksolid_slider', 'rsts_id' => $slider]]));
            $f->track('tl_content', $element);
            $runner->assert($element > 0 && 'blocked_by_usage' === $this->error($runner->call('slider_delete', ['id' => $slider])), 'slider_delete is blocked while an element shows the slider');

            $this->editors($runner, $page, $slider, $other, $first, $text);

            $this->connection->update('tl_content', ['rsts_id' => 0], ['id' => $element]);
            $runner->assert(!$runner->call('slider_delete', ['id' => $slider])->isError && false === $this->connection->fetchOne('SELECT id FROM tl_rocksolid_slide WHERE id = ?', [$first]) && false === $this->connection->fetchOne('SELECT id FROM tl_content WHERE id = ?', [$text]), 'slider_delete deletes the slider with slides and content');
        } finally {
            foreach ($this->ids($name) as $id) {
                foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_rocksolid_slide WHERE pid = ?', [$id]) as $slide) {
                    $this->connection->delete('tl_content', ['pid' => $slide, 'ptable' => 'tl_rocksolid_slide']);
                    $this->connection->delete('tl_rocksolid_slide', ['id' => $slide]);
                }

                $this->connection->delete('tl_rocksolid_slider', ['id' => $id]);
            }

            $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable IN ('tl_rocksolid_slider', 'tl_rocksolid_slide')", [$undo]);

            $f->cleanup();
        }
    }

    private function editors(SmokeRunner $runner, int $page, int $slider, int $other, int $slide, int $text): void
    {
        $f = $this->fixtures;
        $cud = [];

        foreach (['tl_rocksolid_slider', 'tl_rocksolid_slide', 'tl_content'] as $table) {
            $cud = [...$cud, $table.'::create', $table.'::update', $table.'::delete'];
        }

        $fields = ['tl_content::text', 'tl_rocksolid_slider::name', 'tl_rocksolid_slider::type', 'tl_rocksolid_slide::title', 'tl_rocksolid_slide::type'];

        $editor = $f->editor('slider', $page, ['rocksolid_slider'], allowedFields: $fields, elements: ['text'], cud: $cud, groupFields: ['rsts_sliders' => serialize([$slider])]);
        $foreign = $f->editor('otherslider', $page, ['rocksolid_slider'], allowedFields: $fields, elements: ['text'], cud: $cud, groupFields: ['rsts_sliders' => serialize([$other])]);
        $without = $f->editor('noslidermodule', $page, ['page', 'article'], elements: ['text'], cud: $cud);

        $run = fn (mixed $user, \Closure $checks): mixed => $this->securityContext->runAs($user, static fn (): mixed => $checks(new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'))));

        $run(
            $editor,
            function (SmokeRunner $as) use ($runner, $slider, $other, $slide, $text): void {
                $runner->assert([$slider] === $runner->idsOf($as->call('slider_list')->data), 'slider_list (editor) shows only the allowed sliders');
                $runner->assert(!$as->call('slide_update', ['id' => $slide, 'fields' => ['title' => 'Editor']])->isError && !$as->call('content_update', ['id' => $text, 'fields' => ['text' => '<p>Editor</p>']])->isError, 'slide_update and content_update (editor) work in an allowed slider');
                $runner->assert($this->isRefused($as->call('slide_move', ['id' => $slide, 'slider_id' => $other, 'dry_run' => true])), 'slide_move (editor) refuses a slider that is not allowed');
                $runner->assert('permission_denied' === $this->error($as->call('slider_create', ['fields' => ['name' => 'x', 'type' => 'content'], 'dry_run' => true])) && 'permission_denied' === $this->error($as->call('slider_delete', ['id' => $slider, 'dry_run' => true])), 'slider_create and slider_delete (editor) need their permission');
            },
        );

        $run(
            $foreign,
            function (SmokeRunner $as) use ($runner, $slider, $slide, $text): void {
                $runner->assert('not_found' === $this->error($as->call('slider_get', ['id' => $slider])) && 'not_found' === $this->error($as->call('slide_get', ['id' => $slide])) && 'not_found' === $this->error($as->call('content_get', ['id' => $text])), 'a slider that is not allowed, its slides and their content are not visible');
                $runner->assert($this->isRefused($as->call('content_create', ['parent_table' => 'tl_rocksolid_slide', 'parent_id' => $slide, 'fields' => ['type' => 'text', 'text' => 'x'], 'dry_run' => true])), 'content_create (editor) refuses a slide of a slider that is not allowed');
            },
        );

        $run(
            $without,
            function (SmokeRunner $as) use ($runner, $text): void {
                $runner->assert('permission_denied' === $this->error($as->call('slider_list')) && 'permission_denied' === $this->error($as->call('content_get', ['id' => $text])), 'sliders without the slider module are denied');
            },
        );
    }

    private function isRefused(ToolOutcome $outcome): bool
    {
        return \in_array($this->error($outcome), ['not_found', 'permission_denied'], true);
    }

    private function id(ToolOutcome $outcome): int
    {
        return $outcome->isError ? 0 : (int) ($outcome->data['id'] ?? 0);
    }

    /**
     * @return list<int>
     */
    private function ids(string $name): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_rocksolid_slider WHERE name LIKE ?', [$name.'%']));
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }
}
