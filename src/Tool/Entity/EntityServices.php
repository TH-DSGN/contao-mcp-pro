<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Entity;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Writer\RecordWriter;

/**
 * The services every entity tool needs, so that the concrete tools stay small.
 */
final class EntityServices
{
    public function __construct(
        public readonly Connection $connection,
        public readonly PermissionGuard $guard,
        public readonly RecordPresenter $presenter,
        public readonly RecordWriter $writer,
        public readonly Extensions $extensions,
    ) {
    }
}
