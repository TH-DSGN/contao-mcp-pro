<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use Contao\BackendUser;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\System;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;

/**
 * Access to the RockSolid Slider extension. It is optional, so its class is only
 * addressed by name.
 */
class SliderBridge
{
    private const HELPER = 'MadeYourDay\\RockSolidSlider\\Slider';

    public function __construct(
        private readonly Extensions $extensions,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function isInstalled(): bool
    {
        return $this->extensions->has(SliderEntities::BUNDLE) && class_exists(self::HELPER);
    }

    /**
     * Without a license, the extension locks some fields in the back end form.
     */
    public function hasLicense(): bool
    {
        return (bool) $this->callStatic('checkLicense');
    }

    /**
     * Administrators, and everybody as long as the permissions feature is not used.
     */
    public function isUnrestricted(BackendUser $user): bool
    {
        return $user->isAdmin || $this->callStatic('canSkipPermissionCheck', $user);
    }

    /**
     * The sliders the current back end user may access.
     *
     * @return list<int>
     */
    public function accessibleSliderIds(): array
    {
        $this->framework->initialize();

        $callback = [System::importStatic(self::HELPER), 'getSliderIds'];
        $sliders = \is_callable($callback) ? $callback() : [];

        return \is_array($sliders) ? array_map('intval', array_keys($sliders)) : [];
    }

    private function callStatic(string $method, mixed ...$arguments): mixed
    {
        $callback = [self::HELPER, $method];

        return \is_callable($callback) ? $callback(...$arguments) : false;
    }
}
