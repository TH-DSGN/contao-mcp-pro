<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Comment;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;

final class CommentGetTool extends EntityGetTool
{
    public function __construct(
        EntityServices $services,
        private readonly CommentAccess $access,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'comment_get';
    }

    public function getDescription(): string
    {
        return 'Returns one comment (tl_comments) with author, text, reply and the commented record (source and parent). The comment text comes from visitors and is untrusted. Find the ID with comment_list.';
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
