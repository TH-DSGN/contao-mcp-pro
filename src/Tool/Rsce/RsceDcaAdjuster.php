<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Rsce;

use Contao\DataContainer;
use Symfony\Component\HttpFoundation\RequestStack;
use ThDsgn\ContaoMcpBundle\Security\DcaAdjusterInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\DcaSchema;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;

/**
 * RSCE builds the palette and one virtual field per value of an element in the
 * onload callback of the back end form, and its save callbacks assemble rsce_data
 * from those virtual fields. MCP has no such form, so for MCP:
 *
 * - every RSCE content type gets a palette with its standard fields and rsce_data,
 * - rsce_data takes the whole data as an object, checked against the type
 *   configuration by RsceDataNormalizer instead of RSCE's save callback (which
 *   would store the empty data of the virtual fields),
 * - changes of a type to its standard fields (e.g. "mandatory") apply to records
 *   of this type only.
 */
final class RsceDcaAdjuster implements DcaAdjusterInterface
{
    /**
     * Standard fields of RSCE configurations and their legend in the palette.
     */
    private const STANDARD_FIELDS = [
        'headline' => null,
        'text' => '{text_legend},text',
        'image' => '{image_legend},addImage',
    ];

    public function __construct(
        private readonly Extensions $extensions,
        private readonly RsceConfig $config,
        private readonly RsceDataNormalizer $normalizer,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function adjust(string $table): void
    {
        if ('tl_content' !== $table || !$this->extensions->has(RsceConfig::BUNDLE) || !isset($GLOBALS['TL_DCA']['tl_content']['fields']['rsce_data'])) {
            return;
        }

        $field = &$GLOBALS['TL_DCA']['tl_content']['fields']['rsce_data'];
        $field['inputType'] = 'textarea';
        $field['eval'] = ['mcpJson' => true, 'preserveTags' => true, 'allowHtml' => true, 'decodeEntities' => true];
        $field['save_callback'] = [fn (mixed $value, DataContainer $dc): string => $this->save($value, $dc)];
        unset($field);

        foreach (array_keys($this->config->contentTypes()) as $type) {
            $GLOBALS['TL_DCA']['tl_content']['palettes'][$type] ??= $this->palette($type);
            $GLOBALS['TL_DCA']['tl_content'][DcaSchema::OVERRIDES][$type] ??= RsceConfig::standardFieldOverrides($this->config->config($type) ?? []);
        }
    }

    private function palette(string $type): string
    {
        $standard = RsceConfig::standardFields($this->config->config($type) ?? []);
        $fields = isset($GLOBALS['TL_DCA']['tl_content']['fields']['title']) ? 'title,type' : 'type';

        if (\in_array('headline', $standard, true)) {
            $fields .= ',headline';
        }

        $palette = '{type_legend},'.$fields;

        foreach (self::STANDARD_FIELDS as $name => $legend) {
            if (null !== $legend && \in_array($name, $standard, true)) {
                $palette .= ';'.$legend;
            }
        }

        // Other tl_content columns used as "standardField" (e.g. addImage, caption, playerSRC)
        $covered = array_merge(array_keys(self::STANDARD_FIELDS), ['addImage'], $this->subpaletteFields('addImage', $standard));

        $other = array_values(array_filter(
            $standard,
            static fn (string $name): bool => !\in_array($name, $covered, true) && isset($GLOBALS['TL_DCA']['tl_content']['fields'][$name]),
        ));

        if (\in_array('addImage', $standard, true) && !\in_array('image', $standard, true)) {
            $palette .= ';'.self::STANDARD_FIELDS['image'];
        }

        if ([] !== $other) {
            $palette .= ';{rsce_standard_legend},'.implode(',', $other);
        }

        return $palette.';{rsce_legend},rsce_data;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},guests,cssID;{invisible_legend:hide},invisible,start,stop';
    }

    /**
     * Fields of a subpalette, if its selector is one of the standard fields.
     *
     * @param list<string> $standard
     *
     * @return list<string>
     */
    private function subpaletteFields(string $selector, array $standard): array
    {
        if (!\in_array($selector, $standard, true)) {
            return [];
        }

        $subpalette = $GLOBALS['TL_DCA']['tl_content']['subpalettes'][$selector] ?? '';

        return \is_string($subpalette) ? array_values(array_filter(array_map(trim(...), explode(',', $subpalette)))) : [];
    }

    private function save(mixed $value, DataContainer $dc): string
    {
        // The writer posts all values of the current write (like the back end form)
        $type = $this->requestStack->getCurrentRequest()?->request->get('type');
        $type = \is_string($type) && '' !== $type ? $type : (string) ($dc->activeRecord->type ?? '');

        $config = $this->config->config($type);

        if (null === $config) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an RSCE element type, so it has no rsce_data.', $type));
        }

        $fields = \is_array($config['fields'] ?? null) ? $config['fields'] : [];

        // Not passed (new element): empty data like a new element in the back end
        if (null === $value || '' === $value) {
            return $this->encode($this->normalizer->emptyData($fields));
        }

        $data = \is_string($value) ? json_decode($value, true) : null;

        if (!\is_array($data)) {
            throw new \InvalidArgumentException('rsce_data must be an object with the field values (see rsce_type_get).');
        }

        return $this->encode($this->normalizer->normalize($fields, $data));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encode(array $data): string
    {
        return [] === $data ? '{}' : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
