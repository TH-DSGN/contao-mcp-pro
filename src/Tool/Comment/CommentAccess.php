<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Comment;

use Contao\CommentsBundle\Security\ContaoCommentsPermissions;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;

/**
 * Whether the user may manage a comment, decided by its source (news item, event,
 * page …) like in the back end. Contao 5.7+ answers this with
 * ContaoCommentsPermissions::USER_CAN_ACCESS_COMMENT; Contao 5.3 has no voter and
 * uses the tl_comments DCA class, which is asked instead.
 */
class CommentAccess
{
    public function __construct(private readonly PermissionGuard $guard)
    {
    }

    /**
     * @param array<string, mixed> $row
     */
    public function allows(array $row): bool
    {
        $source = (string) ($row['source'] ?? '');
        $parent = (int) ($row['parent'] ?? 0);

        if (class_exists(ContaoCommentsPermissions::class)) {
            return $this->guard->isGranted(ContaoCommentsPermissions::USER_CAN_ACCESS_COMMENT, ['source' => $source, 'parent' => $parent]);
        }

        return $this->legacy($source, $parent);
    }

    private function legacy(string $source, int $parent): bool
    {
        $this->guard->loadDca('tl_comments');

        if (!class_exists('tl_comments', false)) {
            return false;
        }

        $dca = new \tl_comments();

        // Contao 5.3: the DCA class decides with its protected isAllowedToEditComment()
        return (fn (): bool => (bool) $this->isAllowedToEditComment($parent, $source))->call($dca);
    }
}
