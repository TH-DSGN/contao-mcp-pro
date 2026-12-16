<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth;

final class ApiToken
{
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $name,
        public readonly string $hint,
        public readonly int $createdAt,
        public readonly int $expiresAt,
        public readonly int $lastUsedAt,
        public readonly int $revokedAt,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['pid'],
            (string) $row['name'],
            (string) $row['token_hint'],
            (int) $row['created_at'],
            (int) $row['expires_at'],
            (int) $row['last_used_at'],
            (int) $row['revoked_at'],
        );
    }

    public function isValidAt(int $time): bool
    {
        return 0 === $this->revokedAt && $this->expiresAt > $time;
    }
}
