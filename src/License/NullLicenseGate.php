<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\License;

/**
 * Always active. Used until the license server exists (phase 8).
 */
final class NullLicenseGate implements LicenseGateInterface
{
    public function isActive(): bool
    {
        return true;
    }

    public function status(): LicenseStatus
    {
        return new LicenseStatus(true, 'unlicensed_build');
    }
}
