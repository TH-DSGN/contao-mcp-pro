<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use Defuse\Crypto\Key;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The signing key pair (RS256, access tokens) and the encryption key (auth codes,
 * refresh tokens) of the authorization server. Stored in var/mcp/oauth-keys.json
 * with mode 0600 and created on first use.
 */
class OAuthKeyStore
{
    /**
     * @var array{private_key: string, public_key: string, encryption_key: string, created_at: int}|null
     */
    private array|null $keys = null;

    public function __construct(
        private readonly string $projectDir,
        private readonly Filesystem $filesystem = new Filesystem(),
    ) {
    }

    public function getPrivateKey(): string
    {
        return $this->load()['private_key'];
    }

    public function getPublicKey(): string
    {
        return $this->load()['public_key'];
    }

    public function getEncryptionKey(): Key
    {
        return Key::loadFromAsciiSafeString($this->load()['encryption_key']);
    }

    public function getCreatedAt(): int
    {
        return $this->load()['created_at'];
    }

    /**
     * Replaces all keys. Every issued token becomes invalid.
     */
    public function rotate(): void
    {
        $this->keys = $this->generate();
        $this->save($this->keys);
    }

    public function getFile(): string
    {
        return $this->projectDir.'/var/mcp/oauth-keys.json';
    }

    /**
     * @return array{private_key: string, public_key: string, encryption_key: string, created_at: int}
     */
    private function load(): array
    {
        if (null !== $this->keys) {
            return $this->keys;
        }

        $file = $this->getFile();

        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);

            if (\is_array($data) && \is_string($data['private_key'] ?? null) && \is_string($data['public_key'] ?? null) && \is_string($data['encryption_key'] ?? null)) {
                return $this->keys = [
                    'private_key' => $data['private_key'],
                    'public_key' => $data['public_key'],
                    'encryption_key' => $data['encryption_key'],
                    'created_at' => (int) ($data['created_at'] ?? 0),
                ];
            }

            // Never replace existing keys silently: every token would become invalid
            throw new \RuntimeException(\sprintf('The OAuth key file "%s" is not readable or invalid. Run contao:mcp:oauth:rotate-keys to create new keys.', $file));
        }

        $this->rotate();

        return $this->keys ?? throw new \LogicException('No OAuth keys.');
    }

    /**
     * @return array{private_key: string, public_key: string, encryption_key: string, created_at: int}
     */
    private function generate(): array
    {
        $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);

        if (false === $resource || !openssl_pkey_export($resource, $privateKey)) {
            throw new \RuntimeException('Could not generate the OAuth signing key (OpenSSL).');
        }

        $details = openssl_pkey_get_details($resource);

        if (false === $details || !\is_string($details['key'] ?? null)) {
            throw new \RuntimeException('Could not read the OAuth public key (OpenSSL).');
        }

        return [
            'private_key' => $privateKey,
            'public_key' => $details['key'],
            'encryption_key' => Key::createNewRandomKey()->saveToAsciiSafeString(),
            'created_at' => time(),
        ];
    }

    /**
     * @param array<string, mixed> $keys
     */
    private function save(array $keys): void
    {
        $file = $this->getFile();

        // dumpFile() writes to a temporary file and renames it (atomic). It keeps the
        // mode of an existing file, so create it with 0600 first: the keys are never
        // readable by others, not even for a moment.
        if (!is_file($file)) {
            $this->filesystem->mkdir(\dirname($file), 0770);
            $this->filesystem->touch($file);
            $this->filesystem->chmod($file, 0600);
        }

        $this->filesystem->dumpFile($file, json_encode($keys, JSON_THROW_ON_ERROR));
        $this->filesystem->chmod($file, 0600);
    }
}
