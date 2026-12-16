<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Rsce;

/**
 * Element types of madeyourday/contao-rocksolid-custom-elements. The
 * configuration of a type lives in templates/rsce_*_config.php and is read
 * through RSCE's own CustomElements::getConfigByType().
 */
final class RsceConfig
{
    public const BUNDLE = 'RockSolidCustomElementsBundle';

    public const PACKAGE = 'madeyourday/contao-rocksolid-custom-elements';

    private const CUSTOM_ELEMENTS = 'MadeYourDay\RockSolidCustomElements\CustomElements';

    /**
     * Content element types, type => label.
     *
     * @return array<string, string>
     */
    public function contentTypes(): array
    {
        $types = [];

        foreach ((array) ($GLOBALS['TL_CTE'] ?? []) as $elements) {
            foreach ((array) $elements as $type => $class) {
                if (\is_string($type) && str_starts_with($type, 'rsce_')) {
                    $types[$type] = self::label($GLOBALS['TL_LANG']['CTE'][$type] ?? null, $type);
                }
            }
        }

        ksort($types);

        return $types;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function config(string $type): array|null
    {
        if (!str_starts_with($type, 'rsce_')) {
            return null;
        }

        $loader = [self::CUSTOM_ELEMENTS, 'getConfigByType'];

        if (!\is_callable($loader)) {
            return null;
        }

        $config = $loader($type);

        return \is_array($config) ? $config : null;
    }

    public static function label(mixed $label, string $fallback = ''): string
    {
        if (\is_array($label)) {
            $label = $label[0] ?? reset($label);
        }

        return \is_string($label) && '' !== $label ? $label : $fallback;
    }
}
