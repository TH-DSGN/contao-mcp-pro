<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\LanguageLink;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\PageLanguage\LanguageLinks;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class EntryLanguageLinkSetTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly EntryLanguageLinks $links,
        private readonly RecordWriter $writer,
    ) {
    }

    public function getName(): string
    {
        return 'entry_language_link_set';
    }

    public function getDescription(): string
    {
        return 'Links a news item, event or FAQ to its counterpart in the main archive (terminal42/contao-changelanguage), so the language switcher finds the translation. The archive of the entry must name its main archive in "master". Pass main_id 0 to remove the link. Check with entry_language_link_list; for pages use page_language_link_set.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => $this->links->typeProperty(),
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The translated entry, e.g. the English news item.'],
                'main_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Its counterpart in the main archive, e.g. the German news item; 0 removes the link.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['type', 'id', 'main_id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Set language link of an entry', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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
        $id = (int) ($arguments['id'] ?? 0);
        $mainId = (int) ($arguments['main_id'] ?? 0);
        $row = $this->links->entry($type, $id);
        $parent = $this->links->parent($type['parent'], (int) $row['pid']);
        $masterId = (int) $parent['master'];

        if (0 === $masterId) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The %s %d of this entry is a main one or not connected to another language.', $type['label'], (int) $parent['id']), \sprintf('Pass the entry in the other language as "id" and this one as "main_id". If the %s of the other language is not connected yet, set its "master" with %s.', $type['label'], $type['update']));
        }

        if ($mainId > 0) {
            $main = $this->links->entry($type, $mainId);

            if ((int) $main['pid'] !== $masterId) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Record %d is not in the main %s %d.', $mainId, $type['label'], $masterId), \sprintf('Pick the counterpart there with %s.', $type['list']));
            }

            foreach ($this->links->linked($type['table'], $mainId) as $linked) {
                if ((int) $linked['pid'] === (int) $row['pid'] && (int) $linked['id'] !== $id) {
                    throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Record %d is already linked to record %d of the same %s.', $mainId, (int) $linked['id'], $type['label']), 'Remove that link first with main_id 0.');
                }
            }
        }

        $this->links->addFieldToPalettes($type['table'], $type['title']);

        return WriteSchema::response($this->writer->update($type['table'], $id, ['languageMain' => 0 === $mainId ? '' : $mainId], $context, (bool) ($arguments['dry_run'] ?? false)));
    }
}
