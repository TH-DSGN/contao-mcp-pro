<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

use Mcp\Schema\ToolAnnotations;

/**
 * A single MCP tool. Implementations are registered automatically through
 * autoconfiguration; other bundles can contribute tools by implementing this
 * interface (or tagging a service with "contao_mcp.tool").
 */
interface ToolInterface
{
    public const SERVICE_TAG = 'contao_mcp.tool';

    /**
     * snake_case, "<entity>_<action>".
     */
    public function getName(): string;

    /**
     * English: what the tool does, when to use it, which tools to call before or after.
     */
    public function getDescription(): string;

    /**
     * JSON schema of the arguments (type "object").
     *
     * @return array<string, mixed>
     */
    public function getInputSchema(): array;

    public function getAnnotations(): ToolAnnotations|null;

    /**
     * Base tools are always enabled and cannot be switched off in the back end.
     */
    public function isBaseTool(): bool;

    /**
     * @param array<string, mixed> $arguments arguments already validated against the input schema
     *
     * @return array<string, mixed> structured result
     *
     * @throws ToolException
     */
    public function execute(array $arguments, ToolContext $context): array;
}
