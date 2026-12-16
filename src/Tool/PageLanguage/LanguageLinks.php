<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\PageLanguage;

use Doctrine\DBAL\Connection;

/**
 * Language links of terminal42/contao-changelanguage: pages of the non-fallback
 * roots point to their counterpart in the fallback ("master") root with the field
 * languageMain. Roots of the same domain belong together; fallback roots of other
 * domains are joined with languageRoot. The lookups follow the extension's
 * PageFinder, including unpublished pages.
 */
final class LanguageLinks
{
    public const BUNDLE = 'Terminal42ChangeLanguageBundle';

    public const PACKAGE = 'terminal42/contao-changelanguage';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function rootOf(int $pageId): array|null
    {
        $id = $pageId;

        // Walk up to the root (max. 100 levels against broken trees)
        for ($i = 0; $i < 100 && $id > 0; ++$i) {
            $row = $this->connection->fetchAssociative('SELECT id, pid, type, title, language, fallback, dns, languageRoot, published FROM tl_page WHERE id = ?', [$id]);

            if (false === $row) {
                return null;
            }

            if ('root' === $row['type']) {
                return $row;
            }

            $id = (int) $row['pid'];
        }

        return null;
    }

    /**
     * The fallback root that the pages of the given root link to.
     *
     * @param array<string, mixed> $root
     *
     * @return array<string, mixed>|null
     */
    public function masterRoot(array $root): array|null
    {
        $dns = (string) $root['dns'];

        $row = $this->connection->fetchAssociative(
            "SELECT id, title, language, dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND languageRoot = 0 AND (
                dns = ?
                OR dns IN (SELECT dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND id IN (SELECT languageRoot FROM tl_page WHERE type = 'root' AND fallback = '1' AND dns = ?))
                OR dns IN (SELECT dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND languageRoot IN (SELECT id FROM tl_page WHERE type = 'root' AND fallback = '1' AND dns = ?))
            ) ORDER BY sorting LIMIT 1",
            [$dns, $dns, $dns],
        );

        return false === $row ? null : $row;
    }

    /**
     * All roots that share languages with the given root.
     *
     * @param array<string, mixed> $root
     *
     * @return list<array<string, mixed>>
     */
    public function groupRoots(array $root): array
    {
        $dns = (string) $root['dns'];

        return $this->connection->fetchAllAssociative(
            "SELECT id, title, language, fallback, dns, published FROM tl_page WHERE type = 'root' AND (
                dns = ?
                OR dns IN (SELECT dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND id = (SELECT languageRoot FROM tl_page WHERE type = 'root' AND fallback = '1' AND dns = ? LIMIT 1))
                OR dns IN (SELECT dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND languageRoot = (SELECT id FROM tl_page WHERE type = 'root' AND fallback = '1' AND dns = ? LIMIT 1))
                OR dns IN (SELECT dns FROM tl_page WHERE type = 'root' AND fallback = '1' AND languageRoot != 0 AND languageRoot = (SELECT languageRoot FROM tl_page WHERE type = 'root' AND fallback = '1' AND dns = ? LIMIT 1))
            ) ORDER BY sorting",
            [$dns, $dns, $dns, $dns],
        );
    }

    /**
     * The master page and all pages linked to it.
     *
     * @return list<array<string, mixed>>
     */
    public function linkedPages(int $masterPageId): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, pid, type, title, alias, published, languageMain FROM tl_page WHERE id = ? OR languageMain = ? ORDER BY id', [$masterPageId, $masterPageId]);
    }
}
