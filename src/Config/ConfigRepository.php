<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Config;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Reads and atomically writes var/mcp/config.json (temp file + rename, no flock).
 */
class ConfigRepository
{
    private McpConfig|null $config = null;

    public function __construct(
        private readonly string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function get(): McpConfig
    {
        if (null !== $this->config) {
            return $this->config;
        }

        $file = $this->getFile();

        if (!is_file($file)) {
            return $this->config = new McpConfig();
        }

        try {
            $data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);

            return $this->config = McpConfig::fromArray(\is_array($data) ? $data : []);
        } catch (\InvalidArgumentException|\JsonException) {
            // A broken file must never take down routing for the whole site: fall back to
            // the closed default configuration.
            return $this->config = new McpConfig();
        }
    }

    public function save(McpConfig $config): void
    {
        $file = $this->getFile();
        $this->filesystem->mkdir(\dirname($file), 0o770);

        $tmp = $file.'.'.bin2hex(random_bytes(6)).'.tmp';
        if (false === @file_put_contents($tmp, json_encode($config->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))) {
            throw new \RuntimeException('Could not write the MCP configuration file. Check that var/mcp is writable.');
        }

        @chmod($tmp, 0o660);

        if (!@rename($tmp, $file)) {
            @unlink($tmp);

            throw new \RuntimeException('Could not write the MCP configuration file.');
        }

        $this->config = $config;
    }

    public function getFile(): string
    {
        return $this->projectDir.'/var/mcp/config.json';
    }
}
