<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\System;
use Mcp\Schema\ToolAnnotations;
use Psr\Log\LoggerInterface;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Runs purge jobs of the back end module "Maintenance" that only delete data
 * Contao regenerates. Purging tables (search index, versions, undo, system log)
 * is not offered: that data is lost for good.
 */
final class CacheClearTool implements ToolInterface
{
    /**
     * Target => [group in $GLOBALS['TL_PURGE'], job].
     */
    public const TARGETS = [
        'pages' => ['custom', 'pages'],
        'scripts' => ['folders', 'scripts'],
        'images' => ['folders', 'images'],
        'previews' => ['folders', 'previews'],
        'temp' => ['folders', 'temp'],
    ];

    public function __construct(
        private readonly ContaoFramework $framework,
        private readonly PermissionGuard $guard,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getName(): string
    {
        return 'cache_clear';
    }

    public function getDescription(): string
    {
        return 'Clears caches like the back end module "Maintenance": "pages" (the shared HTTP cache of the front end, e.g. when a change does not show up), "scripts" (combined CSS/JS), "images" (resized images, regenerated on demand, can take a while), "previews" (file previews), "temp" (temporary files). Write tools already invalidate the cache of what they change, so only use this when the user asks or a change is not visible. Run with dry_run first.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'targets' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::TARGETS)], 'minItems' => 1, 'uniqueItems' => true, 'default' => ['pages']],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Clear caches', readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->guard->denyUnlessModule('maintenance');

        $targets = $arguments['targets'] ?? ['pages'];
        $targets = \is_array($targets) && [] !== $targets ? array_values(array_unique(array_map('strval', $targets))) : ['pages'];

        if ([] !== ($unknown = array_diff($targets, array_keys(self::TARGETS)))) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown cache "%s".', implode('", "', $unknown)), 'Allowed: '.implode(', ', array_keys(self::TARGETS)).'.');
        }

        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        $this->framework->initialize();
        $cleared = [];

        foreach ($targets as $target) {
            [$group, $job] = self::TARGETS[$target];
            $callback = $GLOBALS['TL_PURGE'][$group][$job]['callback'] ?? null;

            if (!\is_array($callback) || 2 !== \count($callback)) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The cache "%s" cannot be cleared in this Contao version.', $target));
            }

            if (!$dryRun) {
                try {
                    [$class, $method] = $callback;
                    $this->framework->getAdapter(System::class)->importStatic($class)->{$method}();
                } catch (\Throwable $e) {
                    throw new ToolException(ErrorCode::InternalError, \sprintf('The cache "%s" could not be cleared.', $target), 'See the Contao system log.', previous: $e);
                }
            }

            $cleared[] = $target;
        }

        if (!$dryRun) {
            $this->logger->info(\sprintf('Cleared the caches "%s" (via MCP)', implode('", "', $cleared)), ['contao' => new ContaoContext(__METHOD__, ContaoContext::GENERAL, (string) $context->user->username, null, null, 'BE')]);
        }

        return ['dry_run' => $dryRun, 'cleared' => $cleared];
    }
}
