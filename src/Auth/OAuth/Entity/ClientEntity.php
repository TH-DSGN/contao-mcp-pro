<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

/**
 * A public OAuth client (PKCE, no secret), either resolved from a client ID
 * metadata document or registered dynamically.
 */
final class ClientEntity implements ClientEntityInterface
{
    use ClientTrait;
    use EntityTrait;

    /**
     * @param non-empty-string $identifier
     * @param list<string>     $redirectUris
     */
    public function __construct(
        public readonly int $rowId,
        string $identifier,
        string $name,
        array $redirectUris,
        public readonly string $type,
    ) {
        $this->setIdentifier($identifier);

        $this->name = $name;
        $this->redirectUri = $redirectUris;
        $this->isConfidential = false;
    }

    public function supportsGrantType(string $grantType): bool
    {
        return \in_array($grantType, ['authorization_code', 'refresh_token'], true);
    }
}
