<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use ThDsgn\ContaoMcpBundle\Auth\ApiTokenManager;

final class SystemSmokeSection implements SmokeSectionInterface
{
    public function __construct(private readonly ApiTokenManager $tokenManager)
    {
    }

    public function getName(): string
    {
        return 'system';
    }

    public function run(SmokeRunner $runner): void
    {
        $ping = $runner->call('ping');
        $runner->assert(!$ping->isError && true === ($ping->data['pong'] ?? null), 'ping returns pong');

        $info = $runner->call('site_info');

        $runner->assert(!$info->isError && \is_string($info->data['contao_version'] ?? null), 'site_info returns the Contao version');
        $runner->assert(($info->data['user']['username'] ?? null) === $runner->context->user->getUserIdentifier(), 'site_info reports the calling user');

        [$token, $plain] = $this->tokenManager->create((int) $runner->context->user->id, 'smoke-test', 1);

        try {
            $runner->assert($this->tokenManager->verify($plain)?->id === $token->id, 'a new API token verifies');
            $runner->assert(null === $this->tokenManager->verify($plain.'x'), 'a wrong API token is rejected');

            $this->tokenManager->revoke($token->id);
            $runner->assert(null === $this->tokenManager->verify($plain), 'a revoked API token is rejected');
        } finally {
            $this->tokenManager->delete($token->id);
        }
    }
}
