<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Comment;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class CommentDeleteTool extends EntityDeleteTool
{
    public function __construct(
        EntityServices $services,
        private readonly CommentAccess $access,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'comment_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a comment (tl_comments). It is stored in the back end undo list ("Restore"). To hide a comment instead, set published to false with comment_update. Run with dry_run first.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        // The writer asks the voters; Contao 5.3 has none for comments
        $this->prepare();
        $this->fetchReadable((int) ($arguments['id'] ?? 0));

        return parent::execute($arguments, $context);
    }

    protected function isVisible(array $row): bool
    {
        return $this->access->allows($row);
    }

    protected function createDefinition(): EntityDefinition
    {
        return CommentEntities::comment();
    }
}
