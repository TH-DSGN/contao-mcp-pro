<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

final class LicenseStatus
{
    public function __construct(
        public readonly bool $active,
        public readonly string $state,
        public readonly \DateTimeImmutable|null $validUntil = null,
        public readonly string|null $message = null,
    ) {
    }
}
