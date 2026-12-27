<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server;

use Composer\InstalledVersions;
use Mcp\Schema\Tool;
use Mcp\Server\Server;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ThDsgn\ContaoMcpBundle\Config\McpConfig;
use ThDsgn\ContaoMcpBundle\Server\Lazy\LazyTools;
use ThDsgn\ContaoMcpBundle\Server\Lazy\ToolCallTool;
use ThDsgn\ContaoMcpBundle\Server\Lazy\ToolDescribeTool;
use ThDsgn\ContaoMcpBundle\Server\Lazy\ToolsSearchTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolRegistry;

/**
 * Builds a fresh, sessionless mcp/sdk server per request. Without sessions, any
 * PHP worker can answer any request, which keeps shared hosting simple.
 */
final class ServerFactory
{
    public const SERVER_NAME = 'contao-mcp';

    public function __construct(
        private readonly ToolRegistry $registry,
        private readonly ToolExecutor $executor,
        private readonly LoggerInterface|null $logger = null,
    ) {
    }

    public const INSTRUCTIONS = 'Contao CMS. Every call runs with the permissions of the authenticated Contao back end user. Call site_info first to learn about the installation.';

    public const LAZY_INSTRUCTIONS = ' Lazy mode: only a few tools are listed. Find the others with tools_search, read their arguments with tool_describe and run them with tool_call.';

    public function create(McpConfig $config, ToolContext $context): Server
    {
        $builder = Server::builder()
            ->setServerInfo(self::SERVER_NAME, self::getBundleVersion())
            ->setInstructions(self::INSTRUCTIONS.($config->lazyMode ? self::LAZY_INSTRUCTIONS : ''))
            ->setLogger(null === $this->logger ? new NullLogger() : new ContentFreeLogger($this->logger))
        ;

        foreach ($this->listedTools($config) as $tool) {
            $builder->add(
                new Tool($tool->getName(), null, $tool->getInputSchema(), $tool->getDescription(), $tool->getAnnotations()),
                new SdkToolHandler($tool, $this->executor, $context),
            );
        }

        // In lazy mode, tool_call answers for these tools
        $unavailable = $config->lazyMode ? [] : $this->registry->unavailable($config);

        if ([] !== $unavailable) {
            $builder->addRequestHandler(new UnavailableToolsHandler($unavailable, $this->executor, $context));
        }

        return $builder->build();
    }

    /**
     * The tools of tools/list: all enabled tools whose extension is installed, or in
     * lazy mode the base tools and the meta tools that reach the others.
     *
     * @return array<string, ToolInterface>
     */
    public function listedTools(McpConfig $config): array
    {
        $enabled = $this->registry->enabled($config);

        if (!$config->lazyMode) {
            return $enabled;
        }

        $lazy = new LazyTools($enabled, $this->registry->unavailable($config));
        $tools = array_filter($enabled, static fn (ToolInterface $tool): bool => $tool->isBaseTool());

        foreach ([new ToolsSearchTool($lazy), new ToolDescribeTool($lazy), new ToolCallTool($lazy, $this->executor)] as $tool) {
            $tools[$tool->getName()] = $tool;
        }

        return $tools;
    }

    public static function getBundleVersion(): string
    {
        try {
            return InstalledVersions::getPrettyVersion('th-dsgn/contao-mcp-pro') ?? 'dev';
        } catch (\OutOfBoundsException) {
            return 'dev';
        }
    }
}
