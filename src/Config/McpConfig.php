<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Config;

/**
 * Runtime configuration of the MCP endpoint, persisted in var/mcp/config.json.
 */
final class McpConfig
{
    public const DEFAULT_PATH = '/mcp';

    /**
     * @param list<string> $disabledTools
     */
    public function __construct(
        public readonly bool $configured = false,
        public readonly string $path = self::DEFAULT_PATH,
        public readonly string|null $backendUrl = null,
        public readonly AuthMode $authMode = AuthMode::Token,
        public readonly string|null $noneModeUser = null,
        public readonly bool $lazyMode = false,
        public readonly string|null $testEmail = null,
        public readonly array $disabledTools = [],
        public readonly bool $orderCustomerData = false,
    ) {
        if (!self::isValidPath($path)) {
            throw new \InvalidArgumentException(\sprintf('Invalid endpoint path "%s".', $path));
        }

        if (null !== $backendUrl && !self::isValidBackendUrl($backendUrl)) {
            throw new \InvalidArgumentException(\sprintf('Invalid backend URL "%s".', $backendUrl));
        }
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $disabledTools = $data['disabled_tools'] ?? [];

        return new self(
            configured: (bool) ($data['configured'] ?? false),
            path: \is_string($data['path'] ?? null) ? $data['path'] : self::DEFAULT_PATH,
            backendUrl: \is_string($data['backend_url'] ?? null) && '' !== $data['backend_url'] ? $data['backend_url'] : null,
            authMode: AuthMode::tryFrom(\is_string($data['auth_mode'] ?? null) ? $data['auth_mode'] : '') ?? AuthMode::Token,
            noneModeUser: \is_string($data['none_mode_user'] ?? null) && '' !== $data['none_mode_user'] ? $data['none_mode_user'] : null,
            lazyMode: (bool) ($data['lazy_mode'] ?? false),
            testEmail: \is_string($data['test_email'] ?? null) && '' !== $data['test_email'] ? $data['test_email'] : null,
            disabledTools: \is_array($disabledTools) ? array_values(array_filter($disabledTools, 'is_string')) : [],
            orderCustomerData: (bool) ($data['order_customer_data'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'configured' => $this->configured,
            'path' => $this->path,
            'backend_url' => $this->backendUrl,
            'auth_mode' => $this->authMode->value,
            'none_mode_user' => $this->noneModeUser,
            'lazy_mode' => $this->lazyMode,
            'test_email' => $this->testEmail,
            'disabled_tools' => $this->disabledTools,
            'order_customer_data' => $this->orderCustomerData,
        ];
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray(array_merge($this->toArray(), $changes));
    }

    public static function isValidPath(string $path): bool
    {
        return 1 === preg_match('#^(/[a-z0-9][a-z0-9._-]*)+$#', $path);
    }

    public static function isValidBackendUrl(string $url): bool
    {
        $parts = parse_url($url);

        return \is_array($parts)
            && \in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            && isset($parts['host'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }
}
