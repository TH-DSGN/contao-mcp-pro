<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

final class ToolOutcome
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly bool $isError,
    ) {
    }
}
