<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\ClientMetadata;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\ClientMetadataFetcher;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity\ClientEntity;

/**
 * Resolves OAuth clients. URL client IDs are client ID metadata documents, cached
 * for a day (a stale copy is used for up to a week if the document is temporarily
 * unreachable). Other client IDs must have been registered dynamically.
 */
class ClientRepository implements ClientRepositoryInterface
{
    public const TYPE_CIMD = 'cimd';

    public const TYPE_DCR = 'dcr';

    private const CACHE_TTL = 86400;

    private const STALE_TTL = 7 * 86400;

    /**
     * @var array<string, ClientEntity|null>
     */
    private array $resolved = [];

    private bool $cachedOnly = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly ClientMetadataFetcher $fetcher,
    ) {
    }

    public function getClientEntity(string $clientIdentifier): ClientEntityInterface|null
    {
        if ('' === $clientIdentifier) {
            return null;
        }

        if (\array_key_exists($clientIdentifier, $this->resolved)) {
            return $this->resolved[$clientIdentifier];
        }

        $row = $this->connection->fetchAssociative('SELECT * FROM tl_mcp_oauth_client WHERE client_id = ?', [$clientIdentifier]);

        if (ClientMetadataFetcher::isMetadataUrl($clientIdentifier)) {
            $entity = $this->resolveMetadataDocument($clientIdentifier, false === $row ? null : $row);
        } else {
            $entity = false !== $row && self::TYPE_DCR === $row['type'] ? $this->toEntity($row) : null;
        }

        return $this->resolved[$clientIdentifier] = $entity;
    }

    /**
     * Unauthenticated endpoints (token) must not make the server fetch documents or
     * create clients: a client is always resolved on the authorization endpoint
     * first, behind the back end login.
     */
    public function useCachedOnly(): void
    {
        $this->cachedOnly = true;
        $this->resolved = [];
    }

    public function validateClient(string $clientIdentifier, string|null $clientSecret, string|null $grantType): bool
    {
        $client = $this->getClientEntity($clientIdentifier);

        if (!$client instanceof ClientEntity || (null !== $clientSecret && '' !== $clientSecret)) {
            return false;
        }

        if (null !== $grantType && !$client->supportsGrantType($grantType)) {
            return false;
        }

        $this->connection->update('tl_mcp_oauth_client', ['last_used_at' => time()], ['id' => $client->rowId]);

        return true;
    }

    public function register(ClientMetadata $metadata): ClientEntity
    {
        $clientId = 'dcr_'.bin2hex(random_bytes(16));
        $now = time();

        $this->connection->insert('tl_mcp_oauth_client', [
            'tstamp' => $now,
            'client_id' => $clientId,
            'type' => self::TYPE_DCR,
            'name' => $metadata->name,
            'redirect_uris' => json_encode($metadata->redirectUris, JSON_THROW_ON_ERROR),
            'created_at' => $now,
        ]);

        return new ClientEntity((int) $this->connection->lastInsertId(), $clientId, $metadata->name, $metadata->redirectUris, self::TYPE_DCR);
    }

    /**
     * Removes a client and all its tokens. A metadata document client can connect
     * again later, but needs a new user consent.
     */
    public function delete(int $rowId): void
    {
        $this->connection->delete('tl_mcp_oauth_token', ['client' => $rowId]);
        $this->connection->delete('tl_mcp_oauth_client', ['id' => $rowId]);

        $this->resolved = [];
    }

    /**
     * Removes dynamically registered clients that never received a token within a
     * day, and clients unused for the given number of days.
     *
     * @return int Number of removed clients
     */
    public function purgeUnused(int $days = 180): int
    {
        $ids = $this->connection->fetchFirstColumn(
            'SELECT c.id FROM tl_mcp_oauth_client c
            WHERE (c.type = ? AND c.created_at < ? AND NOT EXISTS (SELECT 1 FROM tl_mcp_oauth_token t WHERE t.client = c.id))
                OR (GREATEST(c.last_used_at, c.created_at) < ? AND NOT EXISTS (SELECT 1 FROM tl_mcp_oauth_token t WHERE t.client = c.id AND t.expires_at > ? AND t.revoked_at = 0))',
            [self::TYPE_DCR, time() - 86400, time() - $days * 86400, time()],
        );

        foreach ($ids as $id) {
            $this->delete((int) $id);
        }

        return \count($ids);
    }

    /**
     * @param non-empty-string          $clientId
     * @param array<string, mixed>|null $row
     */
    private function resolveMetadataDocument(string $clientId, array|null $row): ClientEntity|null
    {
        $age = null === $row ? PHP_INT_MAX : time() - (int) $row['fetched_at'];

        if (null !== $row && ($age < self::CACHE_TTL || ($this->cachedOnly && $age < self::STALE_TTL))) {
            return $this->toEntity($row);
        }

        if ($this->cachedOnly) {
            return null;
        }

        $metadata = $this->fetcher->fetch($clientId);

        if (null === $metadata) {
            return null !== $row && $age < self::STALE_TTL ? $this->toEntity($row) : null;
        }

        $now = time();

        $data = [
            'tstamp' => $now,
            'name' => $metadata->name,
            'redirect_uris' => json_encode($metadata->redirectUris, JSON_THROW_ON_ERROR),
            'fetched_at' => $now,
        ];

        if (null === $row) {
            try {
                $this->connection->insert('tl_mcp_oauth_client', [...$data, 'client_id' => $clientId, 'type' => self::TYPE_CIMD, 'created_at' => $now]);
                $rowId = (int) $this->connection->lastInsertId();
            } catch (UniqueConstraintViolationException) {
                // A concurrent request resolved the same client first
                $rowId = (int) $this->connection->fetchOne('SELECT id FROM tl_mcp_oauth_client WHERE client_id = ?', [$clientId]);
            }
        } else {
            $this->connection->update('tl_mcp_oauth_client', $data, ['id' => $row['id']]);
            $rowId = (int) $row['id'];
        }

        return new ClientEntity($rowId, $clientId, $metadata->name, $metadata->redirectUris, self::TYPE_CIMD);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toEntity(array $row): ClientEntity|null
    {
        $uris = json_decode((string) $row['redirect_uris'], true);
        $clientId = (string) $row['client_id'];

        if (!\is_array($uris) || [] === $uris || '' === $clientId) {
            return null;
        }

        return new ClientEntity((int) $row['id'], $clientId, (string) $row['name'], array_values(array_filter($uris, 'is_string')), (string) $row['type']);
    }
}
