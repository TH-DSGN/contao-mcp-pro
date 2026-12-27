<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server;

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ToolHandlerInterface;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

/**
 * Adapts one of our tools to the mcp/sdk handler interface.
 */
final class SdkToolHandler implements ToolHandlerInterface
{
    public function __construct(
        private readonly ToolInterface $tool,
        private readonly ToolExecutor $executor,
        private readonly ToolContext $context,
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function execute(array $arguments, ClientGateway $gateway): CallToolResult
    {
        return $this->call($arguments);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function call(array $arguments): CallToolResult
    {
        $outcome = $this->executor->execute($this->tool, $arguments, $this->context);

        try {
            $json = json_encode($outcome->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $outcome = new ToolOutcome((new ToolException(ErrorCode::InternalError, 'The tool result could not be encoded as JSON.'))->toArray(), true);
            $json = (string) json_encode($outcome->data);
        }

        return new CallToolResult([new TextContent($json)], $outcome->isError, $outcome->data);
    }
}
