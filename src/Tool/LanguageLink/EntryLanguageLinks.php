<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\LanguageLink;

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\PageLanguage\LanguageLinks;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Language links of news items, events and FAQs (terminal42/contao-changelanguage): an
 * archive in another language names its main archive in "master", and its entries name
 * their counterpart there in "languageMain".
 */
final class EntryLanguageLinks
{
    private const TYPES = [
        'news' => ['table' => 'tl_news', 'parent' => 'tl_news_archive', 'title' => 'headline', 'module' => 'news', 'bundle' => 'ContaoNewsBundle', 'package' => 'contao/news-bundle', 'list' => 'news_list', 'update' => 'news_archive_update', 'label' => 'news archive'],
        'event' => ['table' => 'tl_calendar_events', 'parent' => 'tl_calendar', 'title' => 'title', 'module' => 'calendar', 'bundle' => 'ContaoCalendarBundle', 'package' => 'contao/calendar-bundle', 'list' => 'event_list', 'update' => 'calendar_update', 'label' => 'calendar'],
        'faq' => ['table' => 'tl_faq', 'parent' => 'tl_faq_category', 'title' => 'question', 'module' => 'faq', 'bundle' => 'ContaoFaqBundle', 'package' => 'contao/faq-bundle', 'list' => 'faq_list', 'update' => 'faq_category_update', 'label' => 'FAQ category'],
    ];

    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly LanguageLinks $pages,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function typeProperty(): array
    {
        $types = array_keys(array_filter(self::TYPES, fn (array $type): bool => $this->extensions->has($type['bundle'])));

        return ['type' => 'string', 'enum' => [] === $types ? array_keys(self::TYPES) : $types, 'description' => 'Kind of entry.'];
    }

    /**
     * Checks extensions and module and loads the DCAs.
     *
     * @return array{table: string, parent: string, title: string, module: string, bundle: string, package: string, list: string, update: string, label: string}
     *
     * @throws ToolException
     */
    public function prepare(string $name): array
    {
        $this->extensions->require(LanguageLinks::BUNDLE, LanguageLinks::PACKAGE);

        $type = self::TYPES[$name] ?? throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown type "%s".', $name), 'Use '.implode(', ', array_keys(self::TYPES)).'.');

        $this->extensions->require($type['bundle'], $type['package']);

        $this->guard->loadDca($type['parent']);
        $this->guard->loadDca($type['table']);
        $this->guard->denyUnlessModule($type['module']);

        return $type;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function readable(string $table, int $id): array|null
    {
        $row = $id > 0 ? $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $table), [$id]) : false;

        return false !== $row && $this->guard->canRead($table, $row) ? $row : null;
    }

    /**
     * @param array{table: string, list: string} $type
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function entry(array $type, int $id): array
    {
        return $this->readable($type['table'], $id) ?? throw new ToolException(ErrorCode::NotFound, \sprintf('Record %d of "%s" does not exist or is not visible to you.', $id, $type['table']), \sprintf('Call %s to find it.', $type['list']));
    }

    /**
     * @return array<string, mixed>
     */
    public function parent(string $table, int $id): array
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $table), [$id]);

        return false === $row ? ['id' => $id, 'title' => '', 'master' => 0, 'jumpTo' => 0] : $row;
    }

    /**
     * The main archive and the archives in other languages that point to it.
     *
     * @return list<array<string, mixed>>
     */
    public function group(string $parentTable, int $masterId): array
    {
        return $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE id = ? OR master = ? ORDER BY master, id', $parentTable), [$masterId, $masterId]);
    }

    /**
     * The main entry and the entries linked to it.
     *
     * @return list<array<string, mixed>>
     */
    public function linked(string $table, int $mainId): array
    {
        return $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE id = ? OR languageMain = ? ORDER BY languageMain, id', $table), [$mainId, $mainId]);
    }

    /**
     * The language of an archive is the one of its target page.
     *
     * @param array<string, mixed> $parent
     */
    public function language(array $parent): string|null
    {
        $pageId = (int) ($parent['jumpTo'] ?? 0);
        $root = $pageId > 0 ? $this->pages->rootOf($pageId) : null;

        return null === $root ? null : (string) $root['language'];
    }

    /**
     * ChangeLanguage adds the field only in the back end edit form.
     */
    public function addFieldToPalettes(string $table, string $titleField): void
    {
        foreach ($GLOBALS['TL_DCA'][$table]['palettes'] ?? [] as $name => $palette) {
            if (!\is_string($palette) || preg_match('/(^|[,;])languageMain([,;]|$)/', $palette)) {
                continue;
            }

            PaletteManipulator::create()
                ->addField('languageMain', $titleField, PaletteManipulator::POSITION_AFTER, 'title_legend')
                ->applyToPalette((string) $name, $table)
            ;
        }
    }
}
