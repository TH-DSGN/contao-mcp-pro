<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

/**
 * One section of contao:mcp:smoke-test. A section creates its own test data and
 * must remove it again, also when a check fails.
 */
interface SmokeSectionInterface
{
    public const SERVICE_TAG = 'contao_mcp.smoke_section';

    public function getName(): string;

    /**
     * @throws SmokeFailure
     */
    public function run(SmokeRunner $runner): void;
}
