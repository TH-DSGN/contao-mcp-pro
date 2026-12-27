<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server;

use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Answers calls of tools that are not listed because their extension is missing.
 * The tools report the missing package themselves (extension_not_available),
 * which helps more than the "unknown tool" of the SDK.
 *
 * @implements RequestHandlerInterface<CallToolResult>
 */
final class UnavailableToolsHandler implements RequestHandlerInterface
{
    /**
     * @param array<string, ToolInterface> $tools
     */
    public function __construct(
        private readonly array $tools,
        private readonly ToolExecutor $executor,
        private readonly ToolContext $context,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request instanceof CallToolRequest && isset($this->tools[$request->name]);
    }

    /**
     * @return Response<CallToolResult>
     */
    public function handle(Request $request, SessionInterface $session): Response
    {
        \assert($request instanceof CallToolRequest);

        $handler = new SdkToolHandler($this->tools[$request->name], $this->executor, $this->context);

        return new Response($request->getId(), $handler->call($request->arguments));
    }
}
