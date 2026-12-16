<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Applies the DCA adjusters once a tool has loaded a DCA. Contao keeps the DCA
 * per request and may load it again later in the same MCP call (e.g. while
 * building a widget), so the adjusters also run on every further load via the
 * hook. Outside of MCP (back end, front end) the scope is never activated.
 */
final class DcaAdjustments implements ResetInterface
{
    private bool $active = false;

    /**
     * @param iterable<DcaAdjusterInterface> $adjusters
     */
    public function __construct(private readonly iterable $adjusters = [])
    {
    }

    public function apply(string $table): void
    {
        $this->active = true;

        foreach ($this->adjusters as $adjuster) {
            $adjuster->adjust($table);
        }
    }

    #[AsHook('loadDataContainer')]
    public function onLoadDataContainer(string $table): void
    {
        if ($this->active) {
            $this->apply($table);
        }
    }

    public function reset(): void
    {
        $this->active = false;
    }
}
