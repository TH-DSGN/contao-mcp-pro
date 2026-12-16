<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use Doctrine\DBAL\Connection;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\ClientEntity;

/**
 * Stores authorization codes, access and refresh tokens in tl_mcp_oauth_token.
 * Only hashes of the token identifiers are stored.
 */
class TokenStore
{
    public const TYPE_CODE = 'code';

    public const TYPE_ACCESS = 'access';

    public const TYPE_REFRESH = 'refresh';

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function hash(string $identifier): string
    {
        return hash('sha256', $identifier);
    }

    public function persist(string $type, string $identifier, ClientEntityInterface $client, string|null $userId, \DateTimeImmutable $expiresAt, string|null $accessTokenId = null): void
    {
        if (!$client instanceof ClientEntity) {
            throw new \InvalidArgumentException('Unknown client entity.');
        }

        $this->connection->insert('tl_mcp_oauth_token', [
            'tstamp' => time(),
            'type' => $type,
            'token_hash' => self::hash($identifier),
            'client' => $client->rowId,
            'user_id' => (int) $userId,
            'access_token_hash' => null === $accessTokenId ? '' : self::hash($accessTokenId),
            'expires_at' => $expiresAt->getTimestamp(),
        ]);
    }

    public function revoke(string $type, string $identifier): void
    {
        $this->connection->executeStatement(
            'UPDATE tl_mcp_oauth_token SET revoked_at = ?, tstamp = ? WHERE type = ? AND token_hash = ? AND revoked_at = 0',
            [time(), time(), $type, self::hash($identifier)],
        );
    }

    /**
     * Unknown, revoked and expired tokens and tokens of removed clients count as revoked.
     */
    public function isRevoked(string $type, string $identifier): bool
    {
        $row = $this->find($type, $identifier);

        return null === $row || (int) $row['revoked_at'] > 0 || (int) $row['expires_at'] < time() || null === $row['client_row'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $type, string $identifier): array|null
    {
        $row = $this->connection->fetchAssociative(
            'SELECT t.*, c.id AS client_row FROM tl_mcp_oauth_token t LEFT JOIN tl_mcp_oauth_client c ON c.id = t.client WHERE t.type = ? AND t.token_hash = ?',
            [$type, self::hash($identifier)],
        );

        return false === $row ? null : $row;
    }

    /**
     * Revokes every token a user has for a client, e.g. when a refresh token is
     * replayed (token theft).
     */
    public function revokeAllFor(int $clientRowId, int $userId): void
    {
        $this->connection->executeStatement(
            'UPDATE tl_mcp_oauth_token SET revoked_at = ?, tstamp = ? WHERE client = ? AND user_id = ? AND revoked_at = 0',
            [time(), time(), $clientRowId, $userId],
        );
    }

    /**
     * @return int Number of removed rows
     */
    public function purge(int $graceSeconds = 86400): int
    {
        $limit = time() - $graceSeconds;

        return (int) $this->connection->executeStatement(
            'DELETE FROM tl_mcp_oauth_token WHERE expires_at < ? OR (revoked_at > 0 AND revoked_at < ?)',
            [$limit, $limit],
        );
    }

    public function deleteAll(): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM tl_mcp_oauth_token');
    }
}
