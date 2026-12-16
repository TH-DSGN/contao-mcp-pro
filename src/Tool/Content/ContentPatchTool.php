<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

final class ContentPatchTool implements ToolInterface
{
    public function __construct(
        private readonly ContentFields $content,
        private readonly RecordWriter $writer,
        private readonly RecordPresenter $presenter,
    ) {
    }

    public function getName(): string
    {
        return 'content_patch';
    }

    public function getDescription(): string
    {
        return 'Replaces a passage in a text field of a content element (default: "text") without resending the whole text, e.g. to fix a typo or update a price. The search text must occur exactly as often as "expected_count" (default 1), otherwise nothing is changed. Search in the value as content_get returns it (HTML for rich text).';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Content element ID.'],
                'field' => ['type' => 'string', 'default' => 'text', 'description' => 'Text field, e.g. "text", "html", "teaser".'],
                'search' => ['type' => 'string', 'minLength' => 1, 'description' => 'Exact passage to replace (case-sensitive).'],
                'replace' => ['type' => 'string', 'description' => 'Replacement; may be empty to remove the passage.'],
                'expected_count' => ['type' => 'integer', 'minimum' => 1, 'default' => 1, 'description' => 'How often the passage must occur; all occurrences are replaced.'],
                'dry_run' => WriteSchema::DRY_RUN,
            ],
            'required' => ['id', 'search', 'replace'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Patch content element text', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $id = (int) ($arguments['id'] ?? 0);
        $field = (string) ($arguments['field'] ?? 'text');
        $search = (string) ($arguments['search'] ?? '');
        $replace = (string) ($arguments['replace'] ?? '');
        $expected = max(1, (int) ($arguments['expected_count'] ?? 1));

        if ('' === $search) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The search text must not be empty.');
        }

        $row = $this->content->fetch($id);

        $current = \array_key_exists($field, $row) ? $this->presenter->value('tl_content', $field, $row[$field]) : null;

        if (!\is_string($current)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The field "%s" is not a text field of this element.', $field), 'Use content_update for structured fields like the headline.');
        }

        $count = substr_count($current, $search);

        if ($count !== $expected) {
            throw new ToolException(ErrorCode::Conflict, \sprintf('The passage occurs %d times in "%s", expected %d. Nothing was changed.', $count, $field, $expected), 0 === $count ? 'Read the current value with content_get; the search is exact and case-sensitive.' : 'Make the passage longer to be unique or set expected_count.', ['count' => $count]);
        }

        $result = $this->writer->update('tl_content', $id, [$field => str_replace($search, $replace, $current)], $context, (bool) ($arguments['dry_run'] ?? false));

        return [...WriteSchema::response($result), 'replacements' => $count];
    }
}
