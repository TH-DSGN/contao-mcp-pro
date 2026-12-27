<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\PageLanguage;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class PageLanguageLinkListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly LanguageLinks $links,
    ) {
    }

    public function getName(): string
    {
        return 'page_language_link_list';
    }

    public function getDescription(): string
    {
        return 'Shows the language versions of a page (terminal42/contao-changelanguage): the page in the fallback language and every page linked to it in the other language roots, plus the languages that have no linked page yet. For a root page it lists the roots that belong together. Link pages with page_language_link_set.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'page_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Any page of the site (page_list).'],
            ],
            'required' => ['page_id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List language links', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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
        $page = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$id]);

        if (false === $page || !$this->guard->canRead('tl_page', $page)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Page %d does not exist or is not visible to you.', $id), 'Call page_list to find it.');
        }

        $root = $this->links->rootOf($id);
        $master = null === $root ? null : $this->links->masterRoot($root);

        if (null === $root || null === $master) {
            return [
                'page' => $this->describe($page, $root),
                'fallback_root' => null,
                'note' => 'No root page in the fallback language was found for this domain, so there are no language links. Mark one root page as language fallback first.',
                '_untrusted_fields' => ['page'],
            ];
        }

        $roots = [];

        foreach ($this->links->groupRoots($root) as $groupRoot) {
            $roots[(int) $groupRoot['id']] = $groupRoot;
        }

        $result = [
            'page' => $this->describe($page, $root),
            'fallback_root' => ['id' => (int) $master['id'], 'title' => (string) $master['title'], 'language' => (string) $master['language']],
            'roots' => array_values(array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'language' => (string) $r['language'], 'fallback' => (bool) $r['fallback'], 'dns' => (string) $r['dns']], $roots)),
        ];

        if ('root' === $page['type']) {
            return [...$result, '_untrusted_fields' => ['page', 'fallback_root', 'roots']];
        }

        $masterPageId = (int) $root['id'] === (int) $master['id'] ? $id : (int) $page['languageMain'];

        if (0 === $masterPageId) {
            return [
                ...$result,
                'linked' => false,
                'versions' => [],
                'note' => 'This page is not linked to a page in the fallback language. Link it with page_language_link_set.',
                '_untrusted_fields' => ['page', 'fallback_root', 'roots'],
            ];
        }

        $versions = [];
        $hidden = 0;
        $languages = [];

        foreach ($this->links->linkedPages($masterPageId) as $linked) {
            $linkedRoot = $this->links->rootOf((int) $linked['id']);

            if (null === $linkedRoot || !isset($roots[(int) $linkedRoot['id']])) {
                continue;
            }

            $full = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [(int) $linked['id']]);

            if (false === $full || !$this->guard->canRead('tl_page', $full)) {
                ++$hidden;

                continue;
            }

            $versions[] = [...$this->describe($full, $linkedRoot), 'is_fallback' => (int) $linked['id'] === $masterPageId];
            $languages[] = (string) $linkedRoot['language'];
        }

        $missing = array_values(array_diff(array_unique(array_map(static fn (array $r): string => (string) $r['language'], $roots)), $languages));

        return [
            ...$result,
            'linked' => true,
            'versions' => $versions,
            'hidden_versions' => $hidden,
            'missing_languages' => 0 === $hidden ? $missing : null,
            '_untrusted_fields' => ['page', 'fallback_root', 'roots', 'versions'],
        ];
    }

    /**
     * @param array<string, mixed>      $page
     * @param array<string, mixed>|null $root
     *
     * @return array<string, mixed>
     */
    private function describe(array $page, array|null $root): array
    {
        return [
            'id' => (int) $page['id'],
            'title' => (string) $page['title'],
            'type' => (string) $page['type'],
            'published' => (bool) $page['published'],
            'language' => null === $root ? null : (string) $root['language'],
            'root_id' => null === $root ? null : (int) $root['id'],
        ];
    }
}
