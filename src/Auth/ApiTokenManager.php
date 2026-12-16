<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth;

use Doctrine\DBAL\Connection;

/**
 * Creates, verifies and revokes personal API tokens. Tokens are stored as SHA-256
 * hashes; they carry 192 bits of entropy, so a slow hash is not needed.
 */
class ApiTokenManager
{
    public const PREFIX = 'cmcp_';
    public const MAX_LIFETIME_DAYS = 365;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array{0: ApiToken, 1: string} the stored token and the plain token (shown once)
     */
    public function create(int $userId, string $name, int $lifetimeDays): array
    {
        if ($lifetimeDays < 1 || $lifetimeDays > self::MAX_LIFETIME_DAYS) {
            throw new \InvalidArgumentException(\sprintf('The lifetime must be between 1 and %d days.', self::MAX_LIFETIME_DAYS));
        }

        $name = trim($name);

        if ('' === $name || mb_strlen($name) > 128) {
            throw new \InvalidArgumentException('The token name must be between 1 and 128 characters long.');
        }

        $plain = self::PREFIX.bin2hex(random_bytes(24));
        $now = time();

        $this->connection->insert('tl_mcp_token', [
            'pid' => $userId,
            'tstamp' => $now,
            'name' => $name,
            'token_hash' => self::hash($plain),
            'token_hint' => substr($plain, -4),
            'created_at' => $now,
            'expires_at' => $now + $lifetimeDays * 86400,
        ]);

        $token = $this->find((int) $this->connection->lastInsertId()) ?? throw new \RuntimeException('Could not store the token.');

        return [$token, $plain];
    }

    /**
     * Returns the token if the plain value is known, not revoked and not expired.
     */
    public function verify(string $plain): ApiToken|null
    {
        if (!str_starts_with($plain, self::PREFIX) || \strlen($plain) > 128) {
            return null;
        }

        $row = $this->connection->fetchAssociative('SELECT * FROM tl_mcp_token WHERE token_hash = ?', [self::hash($plain)]);

        if (false === $row) {
            return null;
        }

        $token = ApiToken::fromRow($row);
        $now = time();

        if (!$token->isValidAt($now)) {
            return null;
        }

        // Only write once a minute to keep the request path cheap.
        if ($token->lastUsedAt < $now - 60) {
            $this->connection->update('tl_mcp_token', ['last_used_at' => $now], ['id' => $token->id]);
        }

        return $token;
    }

    public function find(int $id): ApiToken|null
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_mcp_token WHERE id = ?', [$id]);

        return false === $row ? null : ApiToken::fromRow($row);
    }

    /**
     * @return list<ApiToken>
     */
    public function findByUser(int|null $userId = null): array
    {
        $rows = null === $userId
            ? $this->connection->fetchAllAssociative('SELECT * FROM tl_mcp_token ORDER BY pid, created_at')
            : $this->connection->fetchAllAssociative('SELECT * FROM tl_mcp_token WHERE pid = ? ORDER BY created_at', [$userId]);

        return array_map(ApiToken::fromRow(...), $rows);
    }

    public function revoke(int $id): bool
    {
        $now = time();

        return $this->connection->executeStatement(
            'UPDATE tl_mcp_token SET revoked_at = ?, tstamp = ? WHERE id = ? AND revoked_at = 0',
            [$now, $now, $id],
        ) > 0;
    }

    public function delete(int $id): void
    {
        $this->connection->delete('tl_mcp_token', ['id' => $id]);
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
