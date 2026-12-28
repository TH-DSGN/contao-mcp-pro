<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use Contao\BackendUser;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use ThDsgn\ContaoMcpBundle\Security\RecordAccessInterface;

/**
 * RockSolid Slider checks its permissions (allowed sliders, create and delete)
 * only in onload callbacks. This asks the extension for them, for sliders, their
 * slides and the content elements of slides.
 */
final class SliderAccess implements RecordAccessInterface
{
    private const MAX_NESTING = 20;

    public function __construct(
        private readonly SliderBridge $slider,
        private readonly Security $security,
        private readonly Connection $connection,
    ) {
    }

    public function isDenied(string $table, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        if (!\in_array($table, [SliderEntities::SLIDER, SliderEntities::SLIDE, 'tl_content'], true) || !$this->slider->isInstalled()) {
            return false;
        }

        $current = $action instanceof CreateAction ? [] : (array) $action->getCurrent();
        $new = $action instanceof CreateAction || $action instanceof UpdateAction ? $action->getNew() ?? [] : [];
        $records = [] === $current ? [$new] : [$current];

        // A move needs access to both parents
        if ($action instanceof UpdateAction && (isset($new['pid']) || isset($new['ptable']))) {
            $records[] = [...$current, ...$new];
        }

        if (SliderEntities::SLIDER === $table) {
            return $this->isSliderDenied($action, (int) ($current['id'] ?? 0));
        }

        foreach ($records as $record) {
            $slideId = 'tl_content' === $table ? $this->slideOfElement($record) : null;

            if ('tl_content' === $table && null === $slideId) {
                continue;
            }

            $sliderId = null === $slideId ? (int) ($record['pid'] ?? 0) : (int) $this->connection->fetchOne('SELECT pid FROM tl_rocksolid_slide WHERE id = ?', [$slideId]);

            if (!$this->canAccess($sliderId)) {
                return true;
            }
        }

        return false;
    }

    private function isSliderDenied(CreateAction|DeleteAction|ReadAction|UpdateAction $action, int $id): bool
    {
        if (!$action instanceof CreateAction && !$this->canAccess($id)) {
            return true;
        }

        $permission = match (true) {
            $action instanceof CreateAction => 'create',
            $action instanceof DeleteAction => 'delete',
            default => null,
        };

        if (null === $permission) {
            return false;
        }

        if (!$this->canAccessModule()) {
            return true;
        }

        $user = $this->security->getUser();

        return !$user instanceof BackendUser || (!$this->slider->isUnrestricted($user) && !$this->security->isGranted('contao_user.rsts_permissions', $permission));
    }

    private function canAccess(int $sliderId): bool
    {
        $user = $this->security->getUser();

        if (!$user instanceof BackendUser || !$this->canAccessModule()) {
            return false;
        }

        return $this->slider->isUnrestricted($user) || \in_array($sliderId, $this->slider->accessibleSliderIds(), true);
    }

    private function canAccessModule(): bool
    {
        return $this->security->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, SliderEntities::MODULE);
    }

    /**
     * The slide a content element belongs to, also for nested elements.
     *
     * @param array<string, mixed> $record
     */
    private function slideOfElement(array $record): int|null
    {
        for ($i = 0; $i < self::MAX_NESTING && 'tl_content' === ($record['ptable'] ?? null); ++$i) {
            $record = $this->connection->fetchAssociative('SELECT pid, ptable FROM tl_content WHERE id = ?', [(int) ($record['pid'] ?? 0)]) ?: [];
        }

        return SliderEntities::SLIDE === ($record['ptable'] ?? null) ? (int) ($record['pid'] ?? 0) : null;
    }
}
