<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

use ThDsgn\ContaoMcpBundle\Config\McpConfig;

final class ToolRegistry
{
    /**
     * Names of the meta tools of the lazy mode (see ServerFactory).
     */
    public const RESERVED_NAMES = ['tools_search', 'tool_describe', 'tool_call'];

    /**
     * @var array<string, ToolInterface>
     */
    private array $tools = [];

    /**
     * @param iterable<ToolInterface> $tools
     */
    public function __construct(iterable $tools)
    {
        foreach ($tools as $tool) {
            $name = $tool->getName();

            if (1 !== preg_match('/^[a-z][a-z0-9]*(_[a-z0-9]+)*$/', $name)) {
                throw new \LogicException(\sprintf('Invalid MCP tool name "%s" in %s.', $name, $tool::class));
            }

            if (\in_array($name, self::RESERVED_NAMES, true)) {
                throw new \LogicException(\sprintf('The MCP tool name "%s" in %s is reserved for the lazy mode.', $name, $tool::class));
            }

            if (isset($this->tools[$name])) {
                throw new \LogicException(\sprintf('The MCP tool "%s" is registered twice (%s, %s).', $name, $this->tools[$name]::class, $tool::class));
            }

            $this->tools[$name] = $tool;
        }

        ksort($this->tools);
    }

    /**
     * @return array<string, ToolInterface>
     */
    public function all(): array
    {
        return $this->tools;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    public function get(string $name): ToolInterface
    {
        return $this->tools[$name] ?? throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown tool "%s".', $name));
    }

    /**
     * @return array<string, ToolInterface>
     */
    public function enabled(McpConfig $config): array
    {
        return array_filter(
            $this->tools,
            static fn (ToolInterface $tool): bool => $tool->isBaseTool() || !\in_array($tool->getName(), $config->disabledTools, true),
        );
    }
}
