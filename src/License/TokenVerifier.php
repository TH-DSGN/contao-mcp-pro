<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Parses "cmcp1.<kid>.<payload>.<signature>" and verifies the Ed25519 signature
 * offline. Instance, domain and expiry are checked by the gate.
 */
class TokenVerifier
{
    public const PREFIX = 'cmcp1';

    public function __construct(private readonly PublicKeyring $keyring)
    {
    }

    /**
     * @throws InvalidTokenException
     */
    public function parse(string $token): LicenseToken
    {
        $parts = explode('.', trim($token));

        if (4 !== \count($parts) || self::PREFIX !== $parts[0] || 1 !== preg_match('/^[a-z0-9]{1,16}$/', $parts[1])) {
            throw new InvalidTokenException('The token format is invalid.');
        }

        [$prefix, $kid, $payload, $signature] = $parts;
        $publicKey = $this->keyring->get($kid);

        if (null === $publicKey) {
            throw new InvalidTokenException(\sprintf('The token was signed with an unknown key "%s".', $kid));
        }

        $rawSignature = self::base64UrlDecode($signature);

        if (null === $rawSignature || SODIUM_CRYPTO_SIGN_BYTES !== \strlen($rawSignature) || !sodium_crypto_sign_verify_detached($rawSignature, $prefix.'.'.$kid.'.'.$payload, $publicKey)) {
            throw new InvalidTokenException('The token signature is invalid.');
        }

        $json = self::base64UrlDecode($payload);

        try {
            $data = null === $json ? null : json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (!\is_array($data)) {
            throw new InvalidTokenException('The token payload is invalid.');
        }

        foreach (['lic', 'iid', 'dom', 'st'] as $field) {
            if (!\is_string($data[$field] ?? null) || '' === $data[$field]) {
                throw new InvalidTokenException(\sprintf('The token field "%s" is missing.', $field));
            }
        }

        foreach (['iat', 'exp'] as $field) {
            if (!\is_int($data[$field] ?? null)) {
                throw new InvalidTokenException(\sprintf('The token field "%s" is missing.', $field));
            }
        }

        $until = $data['until'] ?? null;
        $plan = $data['plan'] ?? null;

        if (null !== $until && !\is_int($until) || (null !== $plan && !\is_string($plan))) {
            throw new InvalidTokenException('The token payload is invalid.');
        }

        return new LicenseToken($data['lic'], $data['iid'], $data['dom'], $data['st'], $plan, $data['iat'], $until, $data['exp']);
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string|null
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]*$/', $data)) {
            return null;
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return false === $decoded ? null : $decoded;
    }
}
