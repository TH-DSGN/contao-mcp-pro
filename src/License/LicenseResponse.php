<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Answer of the license server. Status 0 means the server was not reachable or
 * did not answer with JSON in time.
 */
final class LicenseResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly int $status,
        public readonly array $data = [],
    ) {
    }

    public function isUnavailable(): bool
    {
        return 0 === $this->status || 429 === $this->status || $this->status >= 500;
    }

    public function error(): string|null
    {
        return \is_string($this->data['error'] ?? null) ? $this->data['error'] : null;
    }

    public function string(string $key): string|null
    {
        return \is_string($this->data[$key] ?? null) && '' !== $this->data[$key] ? $this->data[$key] : null;
    }

    /**
     * A URL sent by the server, only if it is a plain https URL (it ends up in a link).
     */
    public function url(string $key): string|null
    {
        $url = $this->string($key);

        return null !== $url && str_starts_with($url, 'https://') && false !== filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }
}
