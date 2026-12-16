<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;
use ThDsgn\ContaoMcpBundle\Tool\ToolRegistry;

/**
 * Helper handed to smoke sections: calls tools in process and records checks.
 */
final class SmokeRunner
{
    /**
     * @var list<array{0: bool, 1: string}>
     */
    private array $checks = [];

    public function __construct(
        public readonly ToolRegistry $registry,
        public readonly ToolExecutor $executor,
        public readonly ToolContext $context,
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function call(string $tool, array $arguments = []): ToolOutcome
    {
        return $this->executor->execute($this->registry->get($tool), $arguments, $this->context);
    }

    /**
     * IDs of the items of a list result.
     *
     * @param array<string, mixed> $data
     *
     * @return list<int>
     */
    public function idsOf(array $data): array
    {
        $ids = [];

        foreach (\is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
            if (\is_array($item) && isset($item['id'])) {
                $ids[] = (int) $item['id'];
            }
        }

        return $ids;
    }

    public function assert(bool $condition, string $label): void
    {
        $this->checks[] = [$condition, $label];

        if (!$condition) {
            throw new SmokeFailure($label);
        }
    }

    /**
     * @return list<array{0: bool, 1: string}>
     */
    public function takeChecks(): array
    {
        $checks = $this->checks;
        $this->checks = [];

        return $checks;
    }
}
