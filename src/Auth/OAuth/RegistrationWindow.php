<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Dynamic client registration (RFC 7591) is only possible while an administrator
 * has opened the registration window. State file: var/mcp/registration.json.
 */
class RegistrationWindow
{
    public const DEFAULT_MINUTES = 15;

    public function __construct(
        private readonly string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function isOpen(): bool
    {
        return $this->getOpenUntil() > time();
    }

    public function getOpenUntil(): int
    {
        $file = $this->getFile();

        if (!is_file($file)) {
            return 0;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return \is_array($data) ? (int) ($data['open_until'] ?? 0) : 0;
    }

    public function open(int $minutes = self::DEFAULT_MINUTES): int
    {
        $until = time() + max(1, min(60, $minutes)) * 60;
        $this->filesystem->dumpFile($this->getFile(), json_encode(['open_until' => $until], JSON_THROW_ON_ERROR));

        return $until;
    }

    public function close(): void
    {
        $this->filesystem->dumpFile($this->getFile(), json_encode(['open_until' => 0], JSON_THROW_ON_ERROR));
    }

    private function getFile(): string
    {
        return $this->projectDir.'/var/mcp/registration.json';
    }
}
