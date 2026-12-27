<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server\Lazy;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * The tools reachable through the meta tools of the lazy mode: the enabled tools
 * of the registry (per request, so disabled tools stay unreachable).
 */
final class LazyTools
{
    /**
     * @param array<string, ToolInterface> $tools
     * @param array<string, ToolInterface> $unavailable tools whose extension is missing: not found by the search, but they name the package when called
     */
    public function __construct(
        private readonly array $tools,
        private readonly array $unavailable = [],
    ) {
    }

    /**
     * @return array<string, ToolInterface>
     */
    public function all(): array
    {
        return $this->tools;
    }

    /**
     * @throws ToolException
     */
    public function get(string $name): ToolInterface
    {
        return $this->tools[$name] ?? $this->unavailable[$name] ?? throw new ToolException(ErrorCode::NotFound, \sprintf('Unknown or disabled tool "%s".', $name), 'Call tools_search to find the right tool.');
    }

    /**
     * @return array<string, bool|string|null>
     */
    public static function annotations(ToolAnnotations|null $annotations): array
    {
        return null === $annotations ? [] : array_filter(
            [
                'title' => $annotations->title,
                'read_only' => $annotations->readOnlyHint,
                'destructive' => $annotations->destructiveHint,
                'idempotent' => $annotations->idempotentHint,
            ],
            static fn (mixed $value): bool => null !== $value,
        );
    }

    /**
     * The first sentence of a description.
     */
    public static function summary(string $description): string
    {
        return 1 === preg_match('/^(.+?[.!?])(\s|$)/s', $description, $matches) ? $matches[1] : $description;
    }
}
