<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Template;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Support\ListArguments;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class TemplateListTool implements ToolInterface
{
    public function __construct(private readonly TemplateRepository $repository)
    {
    }

    public function getName(): string
    {
        return 'template_list';
    }

    public function getDescription(): string
    {
        return 'Lists templates by identifier (e.g. "content_element/text", "ce_text", "fe_page"): by default the custom ones in templates/ (also theme folders), with source "all" also those of Contao and the extensions. "overrides" marks custom templates that replace a template of a bundle. Next: template_get to read one, template_write to change or create one.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'source' => ['type' => 'string', 'enum' => ['custom', 'all'], 'default' => 'custom', 'description' => '"custom": templates/ only; "all": also the templates of Contao and the extensions.'],
                ...ListArguments::schemaProperties(
                    'identifier and path',
                    [
                        'type' => ['type' => 'string', 'enum' => ['twig', 'html5'], 'description' => 'Twig templates or legacy PHP templates (.html5).'],
                        'theme' => ['type' => 'string', 'description' => 'Only templates of this theme folder (slug).'],
                    ],
                ),
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List templates', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->repository->denyUnlessAnyAccess();

        $list = ListArguments::fromArguments($arguments);
        $all = 'all' === ($arguments['source'] ?? 'custom');
        $type = $list->filters['type'] ?? null;
        $theme = $list->filters['theme'] ?? null;
        $items = [];

        foreach ($this->repository->chains() as $identifier => $chain) {
            $hasBundleTemplate = [] !== array_filter($chain, static fn (array $entry): bool => !$entry['custom']);

            foreach ($chain as $entry) {
                if (!$all && !$entry['custom']) {
                    continue;
                }

                $isTwig = TemplateRepository::isTwig($entry['path']);

                if ((null !== $type && ('twig' === $type) !== $isTwig) || (null !== $theme && $entry['theme'] !== $theme) || !$list->matchesQuery([$identifier, $entry['path']])) {
                    continue;
                }

                $mtime = $entry['custom'] ? (int) @filemtime($this->repository->absolute($entry['path'])) : null;

                if (null !== $mtime && !$list->matchesUpdated($mtime)) {
                    continue;
                }

                if ((null !== $list->updatedAfter || null !== $list->updatedBefore) && null === $mtime) {
                    continue;
                }

                if (!$this->repository->canAccess($entry['path'], 'read')) {
                    continue;
                }

                $items[] = [
                    'identifier' => $identifier,
                    'path' => $entry['path'],
                    'name' => $entry['name'],
                    'type' => $isTwig ? 'twig' : 'html5',
                    'custom' => $entry['custom'],
                    'theme' => $entry['theme'],
                    'overrides' => $entry['custom'] && $hasBundleTemplate,
                    'updated_at' => null === $mtime ? null : date(DATE_ATOM, $mtime),
                ];
            }
        }

        return $list->paginate($items);
    }
}
