<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\File;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Lookup of a tl_files record the user may edit (back end: "edit" needs the file
 * operation permission f2).
 */
final class FileRecord
{
    /**
     * @return array<string, mixed>
     *
     * @throws ToolException
     */
    public static function editable(FileRepository $repository, PermissionGuard $guard, string $reference): array
    {
        $guard->denyUnlessModule('files');
        $guard->loadDca('tl_files');

        $row = $repository->resolve($reference);

        if (!$guard->isGranted(ContaoCorePermissions::USER_CAN_RENAME_FILE)) {
            throw new ToolException(ErrorCode::PermissionDenied, 'You may not edit files.', 'Ask an administrator for the file operation permission in your user group.');
        }

        return $row;
    }
}
