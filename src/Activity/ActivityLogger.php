<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Activity;

use Contao\BackendUser;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Writes the MCP activity log (tl_mcp_activity): who called which tool with which
 * result, and rejected logins. Never stores arguments, field contents or tokens.
 * Logging must never break a request, so failures only go to the log.
 */
class ActivityLogger
{
    public const KIND_TOOL = 'tool';

    public const KIND_AUTH_FAILED = 'auth_failed';

    public const KIND_ACCESS_DENIED = 'access_denied';

    public const RESULT_OK = 'ok';

    public const RETENTION_DAYS = 30;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public function logToolCall(BackendUser $user, string $authMethod, string|null $client, string $tool, string $result, int $durationMs): void
    {
        $this->insert([
            'kind' => self::KIND_TOOL,
            'user_id' => (int) $user->id,
            'username' => (string) $user->username,
            'auth_method' => $authMethod,
            'client' => (string) $client,
            'tool' => $tool,
            'result' => $result,
            'duration_ms' => max(0, $durationMs),
        ]);
    }

    /**
     * A request with missing or invalid credentials. Only the anonymized IP address
     * and the error code are stored.
     */
    public function logAuthFailure(string $errorCode, string|null $ip): void
    {
        $this->insert([
            'kind' => self::KIND_AUTH_FAILED,
            'result' => $errorCode,
            'ip' => null === $ip ? '' : IpUtils::anonymize($ip),
        ]);
    }

    /**
     * An authenticated user without the "allow MCP access" permission.
     */
    public function logAccessDenied(BackendUser $user, string $authMethod, string|null $client): void
    {
        $this->insert([
            'kind' => self::KIND_ACCESS_DENIED,
            'user_id' => (int) $user->id,
            'username' => (string) $user->username,
            'auth_method' => $authMethod,
            'client' => (string) $client,
            'result' => 'mcp_access_denied',
        ]);
    }

    /**
     * @return int Number of removed entries
     */
    public function purge(int $days = self::RETENTION_DAYS): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM tl_mcp_activity WHERE tstamp < ?', [time() - $days * 86400]);
    }

    /**
     * @param array<string, int|string> $data
     */
    private function insert(array $data): void
    {
        $data['tstamp'] = time();

        foreach (['client', 'username', 'tool'] as $key) {
            if (isset($data[$key]) && \is_string($data[$key])) {
                $data[$key] = mb_substr($data[$key], 0, 128);
            }
        }

        try {
            $this->connection->insert('tl_mcp_activity', $data);
        } catch (\Throwable $e) {
            $this->logger?->warning('Could not write the MCP activity log: {message}', ['message' => $e->getMessage()]);
        }
    }
}
