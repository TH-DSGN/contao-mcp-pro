<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\BackendUser;
use Contao\CoreBundle\Security\User\ContaoUserProvider;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Test data for smoke sections. Every inserted row is remembered and removed by
 * cleanup(), children before parents.
 */
final class SmokeFixtures
{
    /**
     * @var list<array{0: string, 1: int}>
     */
    private array $rows = [];

    public readonly string $suffix;

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoUserProvider $userProvider,
    ) {
        $this->suffix = bin2hex(random_bytes(4));
    }

    /**
     * Inserts a row with quoted column names ("groups" is a reserved word in MySQL 8).
     *
     * @param array<string, mixed> $row
     */
    public function insert(string $table, array $row): int
    {
        $quoted = [];

        foreach ($row as $column => $value) {
            $quoted[$this->connection->quoteIdentifier($column)] = $value;
        }

        $this->connection->insert($table, $quoted);
        $id = (int) $this->connection->lastInsertId();
        $this->rows[] = [$table, $id];

        return $id;
    }

    /**
     * Also removes the given record later, e.g. one created by a tool.
     */
    public function track(string $table, int $id): void
    {
        $this->rows[] = [$table, $id];
    }

    /**
     * @param array<string, mixed> $extra
     */
    public function page(int $pid, string $type, string $title, array $extra = []): int
    {
        return $this->insert('tl_page', [
            'pid' => $pid,
            'sorting' => 128,
            'tstamp' => time(),
            'title' => $title.' '.$this->suffix,
            'alias' => 'mcp-smoke-'.$this->suffix.'-'.strtolower((string) preg_replace('/\W+/', '-', $title)),
            'type' => $type,
            'published' => 1,
            ...$extra,
        ]);
    }

    /**
     * A back end user in a new group with page mount and modules. With $ownsPage the
     * group gets full permissions on the mounted page (chmod), so the voters grant
     * article access.
     *
     * @param list<string>         $modules
     * @param list<string>         $fileMounts    binary UUIDs of mounted folders
     * @param list<string>         $allowedFields allowed excluded fields ("tl_page::title")
     * @param list<string>         $elements      allowed content element types
     * @param list<string>         $cud           create/update/delete permissions ("tl_content::update", Contao 5.7+)
     * @param array<string, mixed> $groupFields   further columns of the user group, e.g. "calendars"
     */
    public function editor(string $name, int $pageMount, array $modules, bool $mcpAccess = true, bool $ownsPage = true, array $fileMounts = [], array $allowedFields = [], array $elements = [], array $cud = [], array $groupFields = []): BackendUser
    {
        $group = $this->insert('tl_user_group', [
            'tstamp' => time(),
            'name' => 'MCP smoke '.$name.' '.$this->suffix,
            'modules' => serialize($modules),
            'pagemounts' => serialize([(string) $pageMount]),
            'alpty' => serialize(['regular', 'root']),
            'mcp_access' => $mcpAccess ? '1' : '',
            'filemounts' => [] === $fileMounts ? null : serialize($fileMounts),
            'fop' => [] === $fileMounts ? null : serialize(['f1', 'f2', 'f3', 'f4', 'f5']),
            'alexf' => [] === $allowedFields ? null : serialize($allowedFields),
            'elements' => [] === $elements ? null : serialize($elements),
            ...$this->hasColumn('tl_user_group', 'cud') ? ['cud' => [] === $cud ? null : serialize($cud)] : [],
            ...$groupFields,
        ]);

        if ($ownsPage) {
            $this->connection->update(
                'tl_page',
                [
                    'includeChmod' => 1,
                    'cuser' => 0,
                    'cgroup' => $group,
                    'chmod' => serialize(['g1', 'g2', 'g3', 'g4', 'g5', 'g6']),
                ],
                ['id' => $pageMount],
            );
        }

        $username = 'mcp_smoke_'.$name.'_'.$this->suffix;

        $this->insert('tl_user', [
            'tstamp' => time(),
            'username' => $username,
            'name' => $username,
            'email' => $username.'@example.invalid',
            'language' => 'en',
            'groups' => serialize([(string) $group]),
            'inherit' => 'group',
            'password' => '',
            'dateAdded' => time(),
        ]);

        $user = $this->userProvider->loadUserByIdentifier($username);

        if (!$user instanceof BackendUser) {
            throw new SmokeFailure('Could not load the test user.');
        }

        return $user;
    }

    /**
     * Tracks all pages below a page (and the page itself) with their articles and
     * content elements, e.g. records created by tools and listeners.
     */
    public function trackSubtree(int $pageId): void
    {
        $pages = [$pageId];

        for ($level = [$pageId]; [] !== $level;) {
            $level = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_page WHERE pid IN (?)', [$level], [ArrayParameterType::INTEGER]));
            $pages = [...$pages, ...$level];
        }

        $articles = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_article WHERE pid IN (?)', [$pages], [ArrayParameterType::INTEGER]));
        $contents = [];

        for ([$ptable, $pids] = ['tl_article', $articles]; [] !== $pids; [$ptable, $pids] = ['tl_content', $level]) {
            $level = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM tl_content WHERE ptable = ? AND pid IN (?)', [$ptable, $pids], [ParameterType::STRING, ArrayParameterType::INTEGER]));
            $contents = [...$contents, ...$level];
        }

        // Parents first: cleanup() deletes in reverse order
        foreach ([['tl_page', $pages], ['tl_article', $articles], ['tl_content', $contents]] as [$table, $ids]) {
            foreach (array_unique($ids) as $id) {
                $this->track($table, $id);
            }
        }
    }

    public function cleanup(): void
    {
        foreach (array_reverse($this->rows) as [$table, $id]) {
            if ('tl_user' === $table) {
                $this->connection->delete('tl_mcp_token', ['pid' => $id]);
            }

            $this->connection->delete($table, ['id' => $id]);
            $this->connection->delete('tl_version', ['fromTable' => $table, 'pid' => $id]);
        }

        $this->rows = [];
    }

    private function hasColumn(string $table, string $column): bool
    {
        return \array_key_exists($column, array_change_key_case($this->connection->createSchemaManager()->listTableColumns($table)));
    }
}
