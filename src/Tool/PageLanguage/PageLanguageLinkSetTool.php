<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\PageLanguage;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class PageLanguageLinkSetTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly RecordWriter $writer,
        private readonly LanguageLinks $links,
    ) {
    }

    public function getName(): string
    {
        return 'page_language_link_set';
    }

    public function getDescription(): string
    {
        return 'Links a page of a non-fallback language root to its counterpart in the fallback language (terminal42/contao-changelanguage), so the language switcher and hreflang find it. Pass main_page_id 0 to remove the link. Each fallback page can be linked once per language root. Check with page_language_link_list.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page in a non-fallback language root, e.g. the English "About us".'],
                'main_page_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Its counterpart in the fallback language root, e.g. the German "Über uns"; 0 removes the link.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['page_id', 'main_page_id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Set language link', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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
        $this->extensions->require(LanguageLinks::BUNDLE, LanguageLinks::PACKAGE);

        $this->guard->loadDca('tl_page');
        $this->guard->denyUnlessModule('page');

        $id = (int) ($arguments['page_id'] ?? 0);
        $mainId = (int) ($arguments['main_page_id'] ?? 0);
        $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$id]);

        if (false === $page || !$this->guard->canRead('tl_page', $page)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $id), 'Call page_list to find it.');
        }

        if ('root' === $page['type']) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Root pages are not linked with page_language_link_set; roots of one domain belong together automatically.', 'Link the pages below the root instead.');
        }

        $root = $this->links->rootOf($id);
        $master = null === $root ? null : $this->links->masterRoot($root);

        if (null === $root || null === $master) {
            throw new ToolException(ErrorCode::ValidationFailed, 'No root page in the fallback language was found for this domain.', 'Mark one root page as language fallback first.');
        }

        if ((int) $root['id'] === (int) $master['id']) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Page %d is in the fallback language root; the pages of the other languages are linked to it, not the other way round.', $id), 'Call page_language_link_set for the page in the other language with main_page_id '.$id.'.');
        }

        if ($mainId > 0) {
            $main = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$mainId]);
            $mainRoot = $this->links->rootOf($mainId);

            if (false === $main || !$this->guard->canRead('tl_page', $main)) {
                throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $mainId), 'Call page_list to find it.');
            }

            if ('root' === $main['type'] || null === $mainRoot || (int) $mainRoot['id'] !== (int) $master['id']) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Page %d is not a page of the fallback language root "%s" (ID %d).', $mainId, (string) $master['title'], (int) $master['id']), 'Pick the counterpart below that root, e.g. with page_list.');
            }
        }

        $this->addFieldToPalette((string) $page['type']);

        // Like ChangeLanguage's load callback: only pages of the fallback root can be picked
        $GLOBALS['TL_DCA']['tl_page']['fields']['languageMain']['eval']['rootNodes'] = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_page WHERE pid = ? ORDER BY sorting', [(int) $master['id']]));

        return WriteSchema::response($this->writer->update('tl_page', $id, ['languageMain' => $mainId], $context, (bool) ($arguments['dry_run'] ?? false)));
    }

    /**
     * ChangeLanguage adds the field only in the back end edit form; do the same for
     * this page type.
     */
    private function addFieldToPalette(string $type): void
    {
        $palette = $GLOBALS['TL_DCA']['tl_page']['palettes'][$type] ?? null;

        if (!\is_string($palette) || preg_match('/(^|[,;])languageMain([,;]|$)/', $palette)) {
            return;
        }

        PaletteManipulator::create()
            ->addLegend('language_legend', 'meta_legend', PaletteManipulator::POSITION_BEFORE, true)
            ->addField('languageMain', 'language_legend', PaletteManipulator::POSITION_PREPEND)
            ->applyToPalette($type, 'tl_page')
        ;
    }
}
