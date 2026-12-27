<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

/**
 * A tool that only works with an optional bundle. While the bundle is missing,
 * the tool is not listed; calling it anyway returns extension_not_available.
 */
interface ExtensionToolInterface extends ToolInterface
{
    /**
     * @return array{bundle: string, package: string}|null the bundle name of the kernel and the Composer package
     */
    public function getRequiredExtension(): array|null;
}
