<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Reads and atomically writes var/mcp/license.json (temp file + rename, mode 0600). A
 * missing or broken file means "no license" and never an error for the site.
 */
class LicenseStorage
{
    public function __construct(
        private readonly string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function load(): StoredLicense
    {
        $file = $this->getFile();

        if (!is_file($file)) {
            return new StoredLicense();
        }

        try {
            $data = json_decode((string) @file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new StoredLicense();
        }

        return StoredLicense::fromArray(\is_array($data) ? $data : []);
    }

    /**
     * False if the file exists but cannot be read or parsed. Such a file is never
     * overwritten, so a permission problem cannot destroy token and secret.
     */
    public function isReadable(): bool
    {
        $file = $this->getFile();

        if (!file_exists($file)) {
            return true;
        }

        try {
            $data = json_decode((string) @file_get_contents($file), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return \is_array($data);
    }

    public function save(StoredLicense $license): void
    {
        $file = $this->getFile();

        if (!$this->isReadable()) {
            throw new \RuntimeException('The license file var/mcp/license.json exists but cannot be read. Fix its owner and permissions or remove it.');
        }

        $this->filesystem->mkdir(\dirname($file), 0o770);

        $tmp = $file.'.'.bin2hex(random_bytes(6)).'.tmp';
        $previous = umask(0o077);

        try {
            $written = @file_put_contents($tmp, json_encode($license->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } finally {
            umask($previous);
        }

        if (false === $written) {
            throw new \RuntimeException('Could not write the license file. Check that var/mcp is writable.');
        }

        @chmod($tmp, 0o600);

        // Keep the owner when run as root (e.g. a cron job), so the web server can still
        // read it
        if (is_file($file) && \function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            @chown($tmp, (int) fileowner($file));
            @chgrp($tmp, (int) filegroup($file));
        }

        if (!@rename($tmp, $file)) {
            @unlink($tmp);

            throw new \RuntimeException('Could not write the license file.');
        }
    }

    /**
     * Returns the stored instance ID and creates one (UUID v4) on first use.
     */
    public function instanceId(): string
    {
        $license = $this->load();

        if (null !== $license->instanceId) {
            return $license->instanceId;
        }

        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));

        $this->save($license->with(['instance_id' => $id]));

        return $id;
    }

    public function getFile(): string
    {
        return $this->projectDir.'/var/mcp/license.json';
    }
}
