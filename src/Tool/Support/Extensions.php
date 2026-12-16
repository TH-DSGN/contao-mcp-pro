<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Support;

use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Which optional bundles are installed. Tools of a missing bundle answer with
 * extension_not_available (briefing, section 5).
 */
class Extensions
{
    /**
     * @param array<string, string> $bundles kernel.bundles
     */
    public function __construct(private readonly array $bundles)
    {
    }

    public function has(string $bundleName): bool
    {
        return isset($this->bundles[$bundleName]);
    }

    /**
     * @throws ToolException
     */
    public function require(string $bundleName, string $package): void
    {
        if (!$this->has($bundleName)) {
            throw new ToolException(ErrorCode::ExtensionNotAvailable, \sprintf('This needs the package "%s", which is not installed.', $package), \sprintf('Install %s to use this.', $package));
        }
    }
}
