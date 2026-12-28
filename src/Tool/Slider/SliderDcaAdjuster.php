<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Slider;

use ThDsgn\ContaoMcpBundle\Security\DcaAdjusterInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\DcaSchema;

/**
 * Does for MCP what the onload callbacks of RockSolid Slider do for the back end
 * form: fields of the licensed version are not available without a license, and
 * the images of a slider element must be images.
 */
final class SliderDcaAdjuster implements DcaAdjusterInterface
{
    private const LICENSED_FIELDS = [
        SliderEntities::SLIDE => ['videos', 'centerContent', 'autoplay'],
        'tl_content' => ['rsts_content_type', 'rsts_direction', 'rsts_centerContent'],
        'tl_module' => ['rsts_content_type', 'rsts_direction', 'rsts_centerContent'],
    ];

    private const LICENSED_LEGENDS = [
        SliderEntities::SLIDE => 'background_legend',
        'tl_content' => 'rsts_carousel_legend',
        'tl_module' => 'rsts_carousel_legend',
    ];

    /**
     * @param list<string> $imageExtensions
     */
    public function __construct(
        private readonly SliderBridge $slider,
        private readonly array $imageExtensions,
    ) {
    }

    public function adjust(string $table): void
    {
        if (!isset(self::LICENSED_FIELDS[$table]) || !\is_array($GLOBALS['TL_DCA'][$table]['palettes'] ?? null) || !$this->slider->isInstalled()) {
            return;
        }

        if ('tl_content' === $table) {
            $GLOBALS['TL_DCA'][$table][DcaSchema::OVERRIDES]['rocksolid_slider'] ??= ['multiSRC' => ['eval' => ['isGallery' => true, 'isSortable' => true, 'extensions' => implode(',', $this->imageExtensions)]]];
        }

        if ($this->slider->hasLicense()) {
            return;
        }

        foreach ($GLOBALS['TL_DCA'][$table]['palettes'] as $name => $palette) {
            if (\is_string($palette)) {
                $GLOBALS['TL_DCA'][$table]['palettes'][$name] = self::withoutLicensed($palette, self::LICENSED_FIELDS[$table], self::LICENSED_LEGENDS[$table]);
            }
        }
    }

    /**
     * @param list<string> $fields
     */
    public static function withoutLicensed(string $palette, array $fields, string $legend): string
    {
        $groups = [];

        foreach (explode(';', $palette) as $group) {
            if (1 === preg_match('/^\s*\{'.preg_quote($legend, '/').'(:hide)?\}/', $group)) {
                continue;
            }

            $groups[] = implode(',', array_filter(explode(',', $group), static fn (string $field): bool => !\in_array(trim($field), $fields, true)));
        }

        return implode(';', $groups);
    }
}
