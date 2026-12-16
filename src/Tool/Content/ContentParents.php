<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * The parent tables of content elements (tl_content.ptable) and what they need:
 * the back end module and, for optional bundles, the package.
 */
class ContentParents
{
    public const TABLES = ['tl_article', 'tl_news', 'tl_calendar_events', 'tl_content'];

    private const PARENTS = [
        'tl_article' => ['module' => 'article', 'bundle' => null, 'package' => null, 'label' => 'Article', 'hint' => 'Call article_list to find the article.'],
        'tl_news' => ['module' => 'news', 'bundle' => 'ContaoNewsBundle', 'package' => 'contao/news-bundle', 'label' => 'News item', 'hint' => 'Check the ID of the news item.'],
        'tl_calendar_events' => ['module' => 'calendar', 'bundle' => 'ContaoCalendarBundle', 'package' => 'contao/calendar-bundle', 'label' => 'Event', 'hint' => 'Check the ID of the event.'],
        'tl_content' => ['module' => null, 'bundle' => null, 'package' => null, 'label' => 'Content element', 'hint' => 'Call content_list to find the parent element.'],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly Extensions $extensions,
    ) {
    }

    /**
     * Loads the DCAs and checks bundle and module access for a parent table. Parent
     * tables of other extensions are left to Contao's voters.
     *
     * @throws ToolException
     */
    public function prepare(string $ptable): void
    {
        $parent = self::PARENTS[$ptable] ?? null;

        if (null === $parent) {
            $this->guard->loadDca('tl_content');

            return;
        }

        if (null !== $parent['bundle']) {
            $this->extensions->require($parent['bundle'], $parent['package']);
        }

        $this->guard->loadDca($ptable);
        $this->guard->loadDca('tl_content');

        if (null !== $parent['module']) {
            $this->guard->denyUnlessModule($parent['module']);
        }
    }

    /**
     * The parent record, if it exists and the user may read it.
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function fetchReadable(string $ptable, int $pid): array
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteIdentifier($ptable)), [$pid]);

        if (false === $row || !$this->guard->canRead($ptable, $row)) {
            $parent = self::PARENTS[$ptable] ?? ['label' => $ptable, 'hint' => null];

            throw new ToolException(ErrorCode::NotFound, \sprintf('%s %d does not exist or is not visible to you.', $parent['label'], $pid), $parent['hint']);
        }

        return $row;
    }
}
