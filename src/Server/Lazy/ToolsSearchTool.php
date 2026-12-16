<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server\Lazy;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ToolsSearchTool implements ToolInterface
{
    private const MAX_LIMIT = 50;

    public function __construct(private readonly LazyTools $tools)
    {
    }

    public function getName(): string
    {
        return 'tools_search';
    }

    public function getDescription(): string
    {
        return 'Finds the tools of this Contao installation by keywords, e.g. "news create", "page", "form field", "redirect", "template". Only a few tools are listed directly; search here, read the arguments with tool_describe, then run the tool with tool_call. Without "q" it lists all tools.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'q' => ['type' => 'string', 'description' => 'Keywords (English), matched against tool names and descriptions.'],
                'read_only' => ['type' => 'boolean', 'description' => 'Only tools that read (true) or that change something (false).'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => 20],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Search tools', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return true;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $words = preg_split('/[\s,_]+/', strtolower(trim((string) ($arguments['q'] ?? ''))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $readOnly = isset($arguments['read_only']) ? (bool) $arguments['read_only'] : null;
        $limit = max(1, min(self::MAX_LIMIT, (int) ($arguments['limit'] ?? 20)));
        $offset = max(0, (int) ($arguments['offset'] ?? 0));
        $scores = [];

        foreach ($this->tools->all() as $name => $tool) {
            if (null !== $readOnly && $readOnly !== (bool) $tool->getAnnotations()?->readOnlyHint) {
                continue;
            }

            $score = $this->score($tool, $words);

            if ([] === $words || $score > 0) {
                $scores[$name] = $score;
            }
        }

        // Best matches first, then by name
        uksort($scores, static fn (string $a, string $b): int => [$scores[$b], $a] <=> [$scores[$a], $b]);

        $items = [];

        foreach (\array_slice(array_keys($scores), $offset, $limit) as $name) {
            $tool = $this->tools->get($name);
            $items[] = ['name' => $name, 'summary' => LazyTools::summary($tool->getDescription()), ...LazyTools::annotations($tool->getAnnotations())];
        }

        return ['total' => \count($scores), 'items' => $items, 'next' => 'tool_describe with the name, then tool_call'];
    }

    /**
     * Every word counts once: in the name (whole part 6, part of it 3) or else in the
     * description (1). Tools that miss a word score lower.
     *
     * @param list<string> $words
     */
    private function score(ToolInterface $tool, array $words): int
    {
        $parts = explode('_', $tool->getName());
        $description = strtolower($tool->getDescription());
        $score = 0;

        foreach ($words as $word) {
            $stem = rtrim($word, 's');

            if (\in_array($word, $parts, true) || \in_array($stem, $parts, true) || \in_array($word, array_map(static fn (string $part): string => rtrim($part, 's'), $parts), true)) {
                $score += 6;
            } elseif (str_contains($tool->getName(), $stem)) {
                $score += 3;
            } elseif (\strlen($stem) > 2 && str_contains($description, $stem)) {
                ++$score;
            }
        }

        return $score;
    }
}
