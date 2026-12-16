<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server\Lazy;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

final class ToolDescribeTool implements ToolInterface
{
    public function __construct(private readonly LazyTools $tools)
    {
    }

    public function getName(): string
    {
        return 'tool_describe';
    }

    public function getDescription(): string
    {
        return 'Returns the full description and the JSON schema of the arguments of one or more tools found with tools_search. Read it before tool_call.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'names' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'maxItems' => 10, 'description' => 'Tool names, e.g. ["news_create"].'],
            ],
            'required' => ['names'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Describe tools', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return true;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $items = [];

        foreach (array_unique(array_map('strval', (array) ($arguments['names'] ?? []))) as $name) {
            $tool = $this->tools->get($name);

            $items[] = [
                'name' => $name,
                'description' => $tool->getDescription(),
                'input_schema' => $tool->getInputSchema(),
                ...LazyTools::annotations($tool->getAnnotations()),
            ];
        }

        return ['items' => $items];
    }
}
