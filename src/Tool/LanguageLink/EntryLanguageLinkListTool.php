<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\LanguageLink;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\PageLanguage\LanguageLinks;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class EntryLanguageLinkListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly EntryLanguageLinks $links,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'entry_language_link_list';
    }

    public function getDescription(): string
    {
        return 'Shows the language versions of a news item, event or FAQ (terminal42/contao-changelanguage): the entry in the main archive, every entry linked to it, and the archives of other languages without a linked entry. Link entries with entry_language_link_set; for pages use page_language_link_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => $this->links->typeProperty(),
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the entry in any language.'],
            ],
            'required' => ['type', 'id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List language links of an entry', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => LanguageLinks::BUNDLE, 'package' => LanguageLinks::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $type = $this->links->prepare((string) ($arguments['type'] ?? ''));
        $row = $this->links->entry($type, (int) ($arguments['id'] ?? 0));
        $parent = $this->links->parent($type['parent'], (int) $row['pid']);
        $isMain = 0 === (int) $parent['master'];
        $mainId = $isMain ? (int) $row['id'] : (int) $row['languageMain'];
        $archives = [];

        foreach ($this->links->group($type['parent'], $isMain ? (int) $parent['id'] : (int) $parent['master']) as $archive) {
            $archives[(int) $archive['id']] = $archive;
        }

        $versions = [];
        $hidden = 0;
        $found = [];

        // An entry without a link is its only version
        foreach (0 === $mainId ? [$row] : $this->links->linked($type['table'], $mainId) as $linked) {
            $archive = $archives[(int) $linked['pid']] ?? null;

            if (null === $archive) {
                continue;
            }

            $found[(int) $archive['id']] = true;

            if (!$this->guard->canRead($type['table'], $linked)) {
                ++$hidden;

                continue;
            }

            $versions[] = [
                'id' => (int) $linked['id'],
                'title' => html_entity_decode((string) $linked[$type['title']], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'published' => (bool) $linked['published'],
                'language' => $this->links->language($archive),
                'archive_id' => (int) $archive['id'],
                'is_main' => 0 === (int) $archive['master'],
            ];
        }

        $missing = [];

        foreach ($archives as $id => $archive) {
            if (!isset($found[$id]) && $this->guard->canRead($type['parent'], $archive)) {
                $missing[] = ['archive_id' => $id, 'title' => html_entity_decode((string) $archive['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'language' => $this->links->language($archive), 'is_main' => 0 === (int) $archive['master']];
            }
        }

        $result = [
            'type' => $arguments['type'],
            'id' => (int) $row['id'],
            'linked' => \count($versions) + $hidden > 1,
            'versions' => $versions,
            'hidden_versions' => $hidden,
            'missing' => $missing,
        ];

        if (1 === \count($archives)) {
            $result['note'] = \sprintf('No %s in another language is connected to this one. Set "master" of the other one to %d with %s; both need a target page (jumpTo) and these pages must be linked with page_language_link_set.', $type['label'], (int) $parent['id'], $type['update']);
        }

        return [...$result, '_untrusted_fields' => ['versions', 'missing']];
    }
}
