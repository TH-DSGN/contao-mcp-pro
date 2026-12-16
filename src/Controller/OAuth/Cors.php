<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Controller\OAuth;

use Symfony\Component\HttpFoundation\Response;

/**
 * CORS for the public OAuth endpoints (browser based MCP clients). No credentials
 * (cookies) are ever allowed.
 */
final class Cors
{
    public static function allow(Response $response): Response
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');

        return $response;
    }

    public static function preflight(Response $response): Response
    {
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization');
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }
}
