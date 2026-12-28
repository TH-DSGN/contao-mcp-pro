<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Content;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Input schema parts of the content element write tools and the lookup of an
 * existing element with its parent checks.
 */
class ContentFields
{
    public const SCHEMA = [
        'type' => ['type' => 'string', 'description' => 'Element type, e.g. "text", "headline", "image", "hyperlink", "html", "list", "table", "element_group" (required for new elements).'],
        'headline' => [
            'description' => 'Headline as {"value": "...", "unit": "h2"} or just the text.',
            'oneOf' => [
                ['type' => 'string'],
                ['type' => 'object', 'properties' => ['value' => ['type' => 'string'], 'unit' => ['type' => 'string', 'enum' => ['h1', 'h2', 'h3', 'h4', 'h5', 'h6']]]],
            ],
        ],
        'text' => ['type' => 'string', 'description' => 'Rich text (HTML) of text elements.'],
        'invisible' => ['type' => 'boolean', 'description' => 'true hides the element (unpublished).'],
        'singleSRC' => ['type' => 'string', 'description' => 'Image or file as UUID or path.'],
    ];

    public const PARENT_TABLE = ['type' => 'string', 'enum' => ContentParents::TABLES, 'default' => 'tl_article', 'description' => 'Parent table: article (default), news item, event, parent element (nested elements), node or slide.'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ContentParents $parents,
        private readonly PermissionGuard $guard,
    ) {
    }

    /**
     * Loads the element and checks the access to its parent.
     *
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public function fetch(int $id): array
    {
        $this->parents->prepare('tl_content');
        $row = $this->connection->fetchAssociative('SELECT * FROM tl_content WHERE id = ?', [$id]);

        if (false === $row) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Content element %d does not exist or is not visible to you.', $id), 'Call content_list to find the element.');
        }

        $this->parents->prepare((string) $row['ptable']);

        if (!$this->guard->canRead('tl_content', $row)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Content element %d does not exist or is not visible to you.', $id), 'Call content_list to find the element.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array{0: string, 1: int}
     *
     * @throws ToolException
     */
    public function parent(array $arguments): array
    {
        $ptable = (string) ($arguments['parent_table'] ?? 'tl_article');

        if (!\in_array($ptable, ContentParents::TABLES, true)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown parent table "%s".', $ptable), 'Use one of: '.implode(', ', ContentParents::TABLES).'.');
        }

        $pid = (int) ($arguments['parent_id'] ?? 0);

        $this->parents->prepare($ptable);
        $this->parents->requireContentType($ptable, $this->parents->fetchReadable($ptable, $pid));

        return [$ptable, $pid];
    }
}
