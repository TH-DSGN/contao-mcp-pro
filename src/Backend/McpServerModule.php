<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Backend;

use Contao\BackendModule;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\System;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back end module "MCP server" (system group). A classic module because it works
 * unchanged on Contao 5.3 to 6.0; the logic lives in McpServerBackend.
 */
class McpServerModule extends BackendModule
{
    protected $strTemplate = 'be_wildcard';

    public function generate(): string
    {
        $container = System::getContainer();
        $requestStack = $container->get('request_stack');
        $backend = $container->get(McpServerBackend::class);

        $request = $requestStack instanceof RequestStack ? $requestStack->getCurrentRequest() : null;

        if (null === $request || !$backend instanceof McpServerBackend) {
            return '';
        }

        $result = $backend->handle($request);

        if ($result instanceof Response) {
            throw new ResponseException($result);
        }

        return $result;
    }

    protected function compile(): void
    {
    }
}
