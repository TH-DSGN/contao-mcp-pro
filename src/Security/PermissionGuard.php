<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Security;

use Contao\Controller;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\DataContainer;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\TraceableVoter;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Contracts\Service\ResetInterface;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Thin wrapper around Contao's own voters. Permissions are never re-implemented
 * here: every decision is delegated to the security voters of the core.
 */
class PermissionGuard
{
    /**
     * Tables whose voter (from an extension) reads the back end session.
     */
    private const SESSION_TABLES = ['tl_news_category'];

    /**
     * Tables whose voters (from an extension) remember the allowed records.
     */
    private const CACHED_TABLES = ['tl_iso_product'];

    /**
     * @param iterable<RecordAccessInterface> $recordAccess
     * @param iterable<VoterInterface>        $voters
     */
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ContaoFramework $framework,
        private readonly DcaAdjustments|null $dcaAdjustments = null,
        private readonly BackendRequestScope|null $backendScope = null,
        private readonly iterable $recordAccess = [],
        private readonly iterable $voters = [],
    ) {
    }

    /**
     * Voters that remember the allowed records do not know a record that was created
     * after their first decision.
     */
    public function forgetDecisions(string $table): void
    {
        if (!\in_array($table, self::CACHED_TABLES, true)) {
            return;
        }

        foreach ($this->voters as $voter) {
            if ($voter instanceof TraceableVoter) {
                $voter = $voter->getDecoratedVoter();
            }

            if ($voter instanceof ResetInterface) {
                $voter->reset();
            }
        }
    }

    /**
     * Contao's voters expect the DCA of the table to be loaded already.
     */
    public function loadDca(string $table): void
    {
        $this->framework->initialize();
        $this->framework->getAdapter(Controller::class)->loadDataContainer($table);

        $this->dcaAdjustments?->apply($table);
    }

    public function canAccessModule(string $module): bool
    {
        return $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, $module);
    }

    /**
     * @throws ToolException
     */
    public function denyUnlessModule(string $module): void
    {
        if (!$this->canAccessModule($module)) {
            throw new ToolException(ErrorCode::PermissionDenied, \sprintf('You have no access to the back end module "%s".', $module), 'Ask an administrator to grant the module in your user or group settings.');
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    public function canRead(string $table, array $row): bool
    {
        return $this->vote($table, new ReadAction($table, $row));
    }

    /**
     * @param array<string, mixed> $newRecord
     */
    public function canCreate(string $table, array $newRecord): bool
    {
        return $this->vote($table, new CreateAction($table, $newRecord));
    }

    /**
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $newValues null: may the record be edited at all
     */
    public function canUpdate(string $table, array $row, array|null $newValues = null): bool
    {
        return $this->vote($table, new UpdateAction($table, $row, $newValues));
    }

    /**
     * @param array<string, mixed> $row
     */
    public function canDelete(string $table, array $row): bool
    {
        return $this->vote($table, new DeleteAction($table, $row));
    }

    /**
     * Excluded fields need the field permission of the user group.
     */
    public function canEditField(string $table, string $field): bool
    {
        if (!DataContainer::isFieldExcluded($table, $field)) {
            return true;
        }

        return $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE, $table.'::'.$field);
    }

    /**
     * Any other Contao permission, e.g. ContaoCorePermissions::USER_CAN_UPLOAD_FILES.
     */
    public function isGranted(string $attribute, mixed $subject = null): bool
    {
        return $this->authorizationChecker->isGranted($attribute, $subject);
    }

    /**
     * File mounts: the path (relative to the project, e.g. "files/images") is inside
     * a mounted folder.
     */
    public function canAccessPath(string $path): bool
    {
        return $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $path);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    public function filterReadable(string $table, array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row): bool => $this->canRead($table, $row)));
    }

    private function vote(string $table, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        $vote = fn (): bool => $this->authorizationChecker->isGranted(ContaoCorePermissions::DC_PREFIX.$table, $action);

        $granted = null !== $this->backendScope && \in_array($table, self::SESSION_TABLES, true) ? $this->backendScope->run($vote) : $vote();

        if (!$granted) {
            return false;
        }

        foreach ($this->recordAccess as $access) {
            if ($access->isDenied($table, $action)) {
                return false;
            }
        }

        return true;
    }
}
