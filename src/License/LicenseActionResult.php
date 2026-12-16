<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Outcome of a trial start, activation or refresh. The code is one of the
 * server's error codes or a local one (no_domain, development_host,
 * invalid_key_format, server_unavailable, invalid_response, storage_failed,
 * not_due, not_licensed).
 */
final class LicenseActionResult
{
    public function __construct(
        public readonly bool $success,
        public readonly string $code,
        public readonly string|null $serverMessage = null,
        public readonly string|null $portalUrl = null,
    ) {
    }

    public static function ok(string $code): self
    {
        return new self(true, $code);
    }

    public static function error(string $code, LicenseResponse|null $response = null): self
    {
        return new self(false, $code, $response?->string('message'), $response?->url('portal_url'));
    }
}
