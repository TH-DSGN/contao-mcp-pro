<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Contao\BackendUser;
use Contao\CoreBundle\Security\User\ContaoUserProvider;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\McpAccessChecker;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * page_list as administrator, as a restricted editor (page mount) and the MCP access
 * permission. Creates its own pages, group and user and removes them again.
 */
final class PageSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoUserProvider $userProvider,
        private readonly McpSecurityContext $securityContext,
        private readonly McpAccessChecker $accessChecker,
        private readonly PermissionGuard $guard,
    ) {
    }

    public function getName(): string
    {
        return 'pages';
    }

    public function run(SmokeRunner $runner): void
    {
        $suffix = bin2hex(random_bytes(4));
        $pages = [];
        $groups = [];
        $users = [];

        try {
            $root = $pages[] = $this->insertPage(0, 'root', 'MCP smoke '.$suffix, 'mcp-smoke-'.$suffix, ['dns' => 'mcp-smoke-'.$suffix.'.invalid', 'language' => 'en', 'published' => 0]);
            $mounted = $pages[] = $this->insertPage($root, 'regular', 'Mounted', 'mcp-smoke-'.$suffix.'-mounted');
            $child = $pages[] = $this->insertPage($mounted, 'regular', 'Child', 'mcp-smoke-'.$suffix.'-child');
            $other = $pages[] = $this->insertPage($root, 'regular', 'Other', 'mcp-smoke-'.$suffix.'-other', ['sorting' => 256]);

            $editorGroup = $groups[] = $this->insertGroup('MCP smoke editors '.$suffix, [$mounted], '1');
            $noAccessGroup = $groups[] = $this->insertGroup('MCP smoke no access '.$suffix, [$mounted], '');
            $editor = $this->loadUser($users[] = $this->insertUser('mcp_smoke_editor_'.$suffix, $editorGroup));
            $noAccess = $this->loadUser($users[] = $this->insertUser('mcp_smoke_noaccess_'.$suffix, $noAccessGroup));

            $all = $runner->call('page_list', ['root_id' => $root]);
            $runner->assert(!$all->isError && [$root, $mounted, $child, $other] === $runner->idsOf($all->data), 'page_list (admin) lists the whole test tree in back end order');

            $published = $runner->call('page_list', ['root_id' => $root, 'filters' => ['published' => false]]);

            $runner->assert(!$published->isError && [$root] === $runner->idsOf($published->data), 'page_list filters by published');

            $runner->assert($this->accessChecker->hasAccess($editor), 'the MCP permission of a group applies to its members');
            $runner->assert(!$this->accessChecker->hasAccess($noAccess), 'users without the MCP permission are rejected');

            $editorRunner = new SmokeRunner($runner->registry, $runner->executor, new ToolContext($editor, 'smoke_test'));

            $this->securityContext->runAs(
                $editor,
                function () use ($editorRunner, $runner, $root, $mounted, $child, $other): void {
                    $list = $editorRunner->call('page_list');
                    $ids = $list->isError ? [] : $runner->idsOf($list->data);

                    $runner->assert(\in_array($mounted, $ids, true) && \in_array($child, $ids, true), 'page_list (editor) contains the page mount and its children');
                    $runner->assert(!\in_array($other, $ids, true), 'page_list (editor) hides pages outside the page mount');

                    // Contao 5.7+ grants read access to the path above a page mount, 5.3 does not:
                    // the tool must follow whatever the voter decides.
                    $rootRow = $this->connection->fetchAssociative('SELECT * FROM tl_page WHERE id = ?', [$root]) ?: [];
                    $runner->assert(\in_array($root, $ids, true) === $this->guard->canRead('tl_page', $rootRow), 'page_list (editor) shows the parent path exactly when Contao allows it');

                    $outside = $editorRunner->call('page_list', ['root_id' => $other]);
                    $runner->assert($outside->isError && 'not_found' === ($outside->data['error'] ?? null), 'page_list (editor) with a foreign root_id returns not_found');
                },
            );
        } finally {
            foreach ($pages as $id) {
                $this->connection->delete('tl_page', ['id' => $id]);
            }

            foreach ($users as $id) {
                $this->connection->delete('tl_mcp_token', ['pid' => $id]);
                $this->connection->delete('tl_user', ['id' => $id]);
            }

            foreach ($groups as $id) {
                $this->connection->delete('tl_user_group', ['id' => $id]);
            }
        }
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function insertPage(int $pid, string $type, string $title, string $alias, array $extra = []): int
    {
        return $this->insert('tl_page', [
            'pid' => $pid,
            'sorting' => 128,
            'tstamp' => time(),
            'title' => $title,
            'alias' => $alias,
            'type' => $type,
            'published' => 1,
            ...$extra,
        ]);
    }

    /**
     * @param list<int> $pagemounts
     */
    private function insertGroup(string $name, array $pagemounts, string $mcpAccess): int
    {
        return $this->insert('tl_user_group', [
            'tstamp' => time(),
            'name' => $name,
            'modules' => serialize(['page']),
            'pagemounts' => serialize(array_map('strval', $pagemounts)),
            'alpty' => serialize(['regular', 'root']),
            'mcp_access' => $mcpAccess,
        ]);
    }

    private function insertUser(string $username, int $group): int
    {
        return $this->insert('tl_user', [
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
    }

    /**
     * Inserts a row with quoted column names: "groups" is a reserved word in MySQL 8.
     *
     * @param array<string, mixed> $row
     */
    private function insert(string $table, array $row): int
    {
        $quoted = [];

        foreach ($row as $column => $value) {
            $quoted[$this->connection->quoteIdentifier($column)] = $value;
        }

        $this->connection->insert($table, $quoted);

        return (int) $this->connection->lastInsertId();
    }

    private function loadUser(int $id): BackendUser
    {
        $username = (string) $this->connection->fetchOne('SELECT username FROM tl_user WHERE id = ?', [$id]);
        $user = $this->userProvider->loadUserByIdentifier($username);

        if (!$user instanceof BackendUser) {
            throw new SmokeFailure('Could not load the test user.');
        }

        return $user;
    }
}
