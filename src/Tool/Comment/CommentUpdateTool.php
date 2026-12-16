<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Comment;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class CommentUpdateTool extends EntityUpdateTool
{
    public function __construct(
        EntityServices $services,
        private readonly CommentAccess $access,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'comment_update';
    }

    public function getDescription(): string
    {
        return 'Approves, hides or answers a comment (tl_comments): published, addReply and reply, or edits the text, e.g. to remove personal data. Only comments on records the user may edit can be changed. Each save creates a version; MCP sends no notification e-mail.';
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
