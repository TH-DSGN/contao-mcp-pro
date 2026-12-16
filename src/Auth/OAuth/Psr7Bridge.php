<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Auth\OAuth;

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Psr7Bridge
{
    public static function toPsrRequest(Request $request): ServerRequestInterface
    {
        $psr17 = new Psr17Factory();

        return (new PsrHttpFactory($psr17, $psr17, $psr17, $psr17))->createRequest($request);
    }

    public static function newPsrResponse(): ResponseInterface
    {
        return (new Psr17Factory())->createResponse();
    }

    public static function toResponse(ResponseInterface $response): Response
    {
        return (new HttpFoundationFactory())->createResponse($response);
    }
}
