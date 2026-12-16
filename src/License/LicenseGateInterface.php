<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Decides whether the MCP tools may run on this installation. Without an active
 * license, tools answer with "license_inactive"; Contao itself is never affected.
 */
interface LicenseGateInterface
{
    public function isActive(): bool;

    public function status(): LicenseStatus;
}
