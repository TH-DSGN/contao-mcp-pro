<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

/**
 * Adjusts a loaded DCA for MCP: some extensions build palettes or fields only in
 * the onload callbacks of the back end form, which MCP does not run. Called via
 * DcaAdjustments whenever a DCA is (re)loaded during an MCP call, never in the
 * back end. Must be idempotent.
 */
interface DcaAdjusterInterface
{
    public function adjust(string $table): void;
}
