<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class PingTool implements ToolInterface
{
    public function getName(): string
    {
        return 'ping';
    }

    public function getDescription(): string
    {
        return 'Checks that the Contao MCP server is reachable and that authentication works. Returns the server time and the authenticated user name. Use it to test a new connection; call site_info afterwards for details about the installation.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Ping', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return true;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        return [
            'pong' => true,
            'server_time' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'user' => $context->user->getUserIdentifier(),
        ];
    }
}
