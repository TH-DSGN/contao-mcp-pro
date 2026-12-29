<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Composer\InstalledVersions;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\HttpKernel\Kernel;
use ThDsgn\ContaoMcpBundle\License\LicenseGateInterface;
use ThDsgn\ContaoMcpBundle\Server\ServerFactory;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class SiteInfoTool implements ToolInterface
{
    /**
     * Optional packages that unlock additional tools.
     */
    public const OPTIONAL_PACKAGES = [
        'contao/calendar-bundle',
        'contao/news-bundle',
        'contao/faq-bundle',
        'contao/newsletter-bundle',
        'contao/comments-bundle',
        'terminal42/notification_center',
        'terminal42/contao-url-rewrite',
        'terminal42/contao-leads',
        'madeyourday/contao-rocksolid-custom-elements',
        'terminal42/contao-changelanguage',
        'codefog/contao-news_categories',
        'terminal42/contao-node',
        'madeyourday/contao-rocksolid-slider',
        'madeyourday/contao-rocksolid-columns',
        'isotope/isotope-core',
    ];

    public function __construct(
        private readonly LicenseGateInterface $licenseGate,
        private readonly string $environment,
    ) {
    }

    public function getName(): string
    {
        return 'site_info';
    }

    public function getDescription(): string
    {
        return 'Returns an overview of this Contao installation: Contao, PHP and Symfony versions, which optional extensions are installed (they decide which tools work), the authenticated user and the license state. Call it first in a new conversation, before using content tools.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Site info', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return true;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $extensions = [];

        foreach (self::OPTIONAL_PACKAGES as $package) {
            $extensions[$package] = InstalledVersions::isInstalled($package) ? InstalledVersions::getPrettyVersion($package) : null;
        }

        $license = $this->licenseGate->status();

        return [
            'contao_version' => InstalledVersions::getPrettyVersion('contao/core-bundle'),
            'php_version' => PHP_VERSION,
            'symfony_version' => Kernel::VERSION,
            'mcp_bundle_version' => ServerFactory::getBundleVersion(),
            'environment' => $this->environment,
            'timezone' => date_default_timezone_get(),
            'extensions' => $extensions,
            'user' => [
                'username' => $context->user->getUserIdentifier(),
                'name' => (string) $context->user->name,
                'admin' => (bool) $context->user->isAdmin,
                'language' => (string) $context->user->language,
                'auth_method' => $context->authMethod,
            ],
            'license' => [
                'active' => $license->active,
                'state' => $license->state,
                'valid_until' => $license->validUntil?->format(\DateTimeInterface::ATOM),
                'message' => $license->message,
            ],
        ];
    }
}
