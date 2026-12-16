<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth\Entity;

use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\UserEntityInterface;

/**
 * The back end user (tl_user.id) who approved the authorization request.
 */
final class UserEntity implements UserEntityInterface
{
    use EntityTrait;

    /**
     * @param positive-int $userId
     */
    public function __construct(int $userId)
    {
        $this->setIdentifier((string) $userId);
    }
}
