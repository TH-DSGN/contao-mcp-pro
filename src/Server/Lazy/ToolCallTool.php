<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Server\Lazy;

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolExecutor;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Runs a tool of the lazy mode like a direct call: the arguments are checked
 * against its schema and the tool runs through the executor (license, error
 * format, activity log).
 */
final class ToolCallTool implements ToolInterface
{
    public function __construct(
        private readonly LazyTools $tools,
        private readonly ToolExecutor $executor,
        private readonly SchemaValidator $validator = new SchemaValidator(),
    ) {
    }

    public function getName(): string
    {
        return 'tool_call';
    }

    public function getDescription(): string
    {
        return 'Runs a tool found with tools_search, with the arguments described by tool_describe. The result and the errors are the same as when calling the tool directly; follow the rules of its description (e.g. dry_run first, ask before deleting).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Tool name, e.g. "news_create".'],
                'arguments' => ['type' => 'object', 'description' => 'Arguments of the tool as described by tool_describe.'],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        // Can run any tool, also destructive ones
        return new ToolAnnotations(title: 'Call a tool', readOnlyHint: false, destructiveHint: true, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return true;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $tool = $this->tools->get((string) ($arguments['name'] ?? ''));
        $toolArguments = $arguments['arguments'] ?? [];

        if (!\is_array($toolArguments)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The arguments must be an object.');
        }

        $errors = $this->validator->validateAgainstJsonSchema(self::objects($toolArguments, $tool->getInputSchema()), $tool->getInputSchema());

        if ([] !== $errors) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Invalid arguments for "%s": %s', $tool->getName(), implode('; ', array_map(static fn (array $error): string => ('' === $error['pointer'] ? '' : $error['pointer'].': ').$error['message'], \array_slice($errors, 0, 5)))), 'Call tool_describe for the schema.');
        }

        $outcome = $this->executor->execute($tool, $toolArguments, $context);

        if ($outcome->isError) {
            $data = $outcome->data;
            $details = \is_array($data['details'] ?? null) ? $data['details'] : [];

            throw new ToolException(ErrorCode::tryFrom((string) ($data['error'] ?? '')) ?? ErrorCode::InternalError, (string) ($data['message'] ?? 'The tool failed.'), isset($data['hint']) ? (string) $data['hint'] : null, $details);
        }

        return $outcome->data;
    }

    /**
     * The arguments arrive as arrays, so an empty JSON object {} became []. Turn the
     * values the schema expects as objects back into objects, like the SDK sees them
     * in a direct call.
     *
     * @param array<string, mixed> $schema
     */
    public static function objects(mixed $value, array $schema): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        $type = $schema['type'] ?? null;

        if ('object' === $type || (\is_array($type) && \in_array('object', $type, true) && !\in_array('array', $type, true))) {
            $object = new \stdClass();

            foreach ($value as $key => $item) {
                $property = $schema['properties'][$key] ?? $schema['additionalProperties'] ?? [];
                $object->{$key} = self::objects($item, \is_array($property) ? $property : []);
            }

            return $object;
        }

        if ('array' === $type && \is_array($schema['items'] ?? null)) {
            return array_map(static fn (mixed $item): mixed => self::objects($item, $schema['items']), $value);
        }

        return $value;
    }
}
