<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Version;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Finds a versioned record the user may read. Users and members are excluded.
 */
final class VersionRecords
{
    public const TABLE_PROPERTY = ['type' => 'string', 'pattern' => '^tl_[a-z0-9_]+$', 'description' => 'Table of the record, e.g. "tl_content", "tl_page", "tl_news", "tl_calendar_events".'];

    /**
     * Versions of users and members contain password hashes and 2FA data; a restore
     * would bring back old passwords. Tables of this bundle hold tokens. Payment
     * methods and shop configurations of Isotope hold credentials of payment
     * providers and bank details.
     */
    private const EXCLUDED = ['tl_user', 'tl_member', 'tl_iso_config', 'tl_iso_payment'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
    ) {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function fetch(string $table, int $id): array
    {
        if (\in_array(strtolower($table), self::EXCLUDED, true) || str_starts_with(strtolower($table), 'tl_mcp_')) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('Versions of "%s" are not available via MCP (they contain passwords, tokens or bank details).', $table), 'Use the version menu in the back end.');
        }

        try {
            $this->guard->loadDca($table);
        } catch (\Throwable) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown table "%s".', $table));
        }

        if (!\is_array($GLOBALS['TL_DCA'][$table]['fields'] ?? null) || !\in_array(strtolower($table), array_map('strtolower', $this->connection->createSchemaManager()->listTableNames()), true)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown table "%s".', $table));
        }

        if (!($GLOBALS['TL_DCA'][$table]['config']['enableVersioning'] ?? false)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Records of "%s" are not versioned.', $table));
        }

        $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteIdentifier($table)), [$id]);

        // The voters of child tables need the DCA of the parent table
        foreach (array_unique([(string) ($row['ptable'] ?? ''), (string) ($GLOBALS['TL_DCA'][$table]['config']['ptable'] ?? '')]) as $ptable) {
            if ('' !== $ptable && false !== $row) {
                try {
                    $this->guard->loadDca($ptable);
                } catch (\Throwable) {
                }
            }
        }

        if (false === $row || !$this->guard->canRead($table, $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Record %d of "%s" does not exist or is not visible to you.', $id, $table), 'Deleted records are not versioned any more; restore them in the back end ("Restore").');
        }

        return $row;
    }
}
