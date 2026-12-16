<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Composer\InstalledVersions;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class InstalledBundlesTool implements ToolInterface
{
    private const PACKAGE_TYPES = ['contao-bundle', 'contao-module', 'symfony-bundle'];

    /**
     * @param array<string, class-string> $bundles
     */
    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly array $bundles,
    ) {
    }

    public function getName(): string
    {
        return 'installed_bundles';
    }

    public function getDescription(): string
    {
        return 'Lists the installed Contao extensions and Symfony bundles with their versions (Composer packages of type contao-bundle, contao-module and symfony-bundle) and the active bundles of the kernel. Only for administrators. site_info shows the optional extensions that unlock tools.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'description' => 'Only packages and bundles whose name contains this text.'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Installed bundles', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        if (!$this->guard->isGranted('ROLE_ADMIN')) {
            throw new ToolException(ErrorCode::PermissionDenied, 'Only administrators may list the installed bundles.');
        }

        $q = strtolower(trim((string) ($arguments['q'] ?? '')));
        $packages = [];

        foreach (self::PACKAGE_TYPES as $type) {
            foreach (InstalledVersions::getInstalledPackagesByType($type) as $name) {
                if ('' !== $q && !str_contains(strtolower($name), $q)) {
                    continue;
                }

                $packages[$name] = ['name' => $name, 'type' => $type, 'version' => InstalledVersions::getPrettyVersion($name)];
            }
        }

        ksort($packages);

        $bundles = array_keys($this->bundles);

        if ('' !== $q) {
            $bundles = array_values(array_filter($bundles, static fn (string $name): bool => str_contains(strtolower($name), $q)));
        }

        return ['packages' => array_values($packages), 'bundles' => $bundles];
    }
}
