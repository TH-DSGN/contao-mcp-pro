<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Unauthenticated reachability check. Deliberately reveals no internals.
 */
final class HealthzController
{
    public function __invoke(): JsonResponse
    {
        $response = new JsonResponse(['status' => 'ok']);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
