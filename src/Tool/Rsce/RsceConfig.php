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

    /**
     * Columns of tl_content that an element type uses directly: the "standardFields" of the
     * configuration and the fields with the input type "standardField" (RSCE then shows the
     * tl_content field itself, and the value is not part of rsce_data).
     *
     * @param array<string, mixed> $config
     *
     * @return list<string>
     */
    public static function standardFields(array $config): array
    {
        $names = array_filter((array) ($config['standardFields'] ?? []), \is_string(...));

        foreach (\is_array($config['fields'] ?? null) ? $config['fields'] : [] as $name => $field) {
            if (\is_string($name) && \is_array($field) && 'standardField' === ($field['inputType'] ?? null)) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Changes an element type makes to its "standardField" fields (e.g. an optional
     * file), merged into the tl_content field by RSCE's back end form.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, array<string, mixed>>
     */
    public static function standardFieldOverrides(array $config): array
    {
        $overrides = [];

        foreach (\is_array($config['fields'] ?? null) ? $config['fields'] : [] as $name => $field) {
            if (!\is_string($name) || !\is_array($field) || 'standardField' !== ($field['inputType'] ?? null)) {
                continue;
            }

            // The input type stays the one of tl_content, labels only matter in the form
            unset($field['inputType'], $field['label']);

            if ([] !== $field) {
                $overrides[$name] = $field;
            }
        }

        return $overrides;
    }

    public static function label(mixed $label, string $fallback = ''): string
    {
        if (\is_array($label)) {
            $label = $label[0] ?? reset($label);
        }

        return \is_string($label) && '' !== $label ? $label : $fallback;
    }
}
