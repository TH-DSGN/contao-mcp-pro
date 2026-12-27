<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Composer\InstalledVersions;
use Contao\Input;
use Contao\InputEncodingMode;
use Contao\Widget;

/**
 * Encodes text input exactly like Widget::getPost() of the installed Contao
 * version: Contao 5 stores plain text HTML-encoded, Contao 6 stores it raw. Rich
 * text (allowHtml) is sanitized in both.
 */
class InputEncoder
{
    private bool|null $legacyEncoding = null;

    public function encode(Widget $widget, mixed $value): mixed
    {
        if (!\is_string($value) && !\is_array($value)) {
            return $value;
        }

        // The widget reads the unchanged request value (e.g. an expression)
        if ($widget->__get('useRawRequestData')) {
            return $value;
        }

        // decodeEntities only exists in Contao 5
        return $this->encodeValue($value, (bool) $widget->allowHtml, (bool) $widget->preserveTags, $this->usesLegacyEncoding() && (bool) $widget->__get('decodeEntities'));
    }

    /**
     * Like encode(), for values without a widget (e.g. the fields inside RSCE data).
     * The flags follow Widget::getAttributesFromDca(): see attributesFromEval().
     *
     * @param string|array<mixed> $value
     *
     * @return ($value is string ? string : array<mixed>)
     */
    public function encodeValue(array|string $value, bool $allowHtml, bool $preserveTags, bool $decodeEntities): array|string
    {
        if (!$this->usesLegacyEncoding()) {
            return !$allowHtml || $preserveTags ? $value : Input::encodeInputRecursive($value, InputEncodingMode::sanitizeHtml, false);
        }

        $mode = match (true) {
            $preserveTags => InputEncodingMode::encodeNone,
            $allowHtml => $decodeEntities ? InputEncodingMode::sanitizeHtml : InputEncodingMode::encodeAll,
            default => $decodeEntities ? InputEncodingMode::encodeLessThanSign : InputEncodingMode::encodeAll,
        };

        // The back end form shows stored values decoded, so the submitted value is plain
        // text. Decode first, so that values read via MCP can be written back without
        // double encoding.
        if (InputEncodingMode::encodeAll === $mode || InputEncodingMode::encodeLessThanSign === $mode) {
            $value = self::decode($value);
        }

        return Input::encodeInputRecursive($value, $mode, false);
    }

    /**
     * The widget flags Widget::getAttributesFromDca() derives from an eval array.
     *
     * @param array<string, mixed> $eval
     *
     * @return array{allowHtml: bool, preserveTags: bool, decodeEntities: bool}
     */
    public static function attributesFromEval(array $eval): array
    {
        $preserveTags = (bool) ($eval['preserveTags'] ?? false);
        $rte = \is_string($eval['rte'] ?? null) ? $eval['rte'] : '';
        $allowHtml = $preserveTags || (isset($eval['allowHtml']) ? (bool) $eval['allowHtml'] : ('ace|html' === $rte || str_starts_with($rte, 'tiny')));

        return [
            'allowHtml' => $allowHtml,
            'preserveTags' => $preserveTags,
            'decodeEntities' => $allowHtml || (bool) ($eval['decodeEntities'] ?? false),
        ];
    }

    /**
     * @param string|array<mixed> $value
     *
     * @return ($value is string ? string : array<mixed>)
     */
    public static function decode(array|string $value): array|string
    {
        if (\is_string($value)) {
            return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return array_map(static fn (mixed $item): mixed => \is_string($item) || \is_array($item) ? self::decode($item) : $item, $value);
    }

    /**
     * Contao 5.x reads widget input through Input::post() and friends.
     */
    public function usesLegacyEncoding(): bool
    {
        if (null !== $this->legacyEncoding) {
            return $this->legacyEncoding;
        }

        try {
            $version = InstalledVersions::getVersion('contao/core-bundle');
        } catch (\OutOfBoundsException) {
            $version = null;
        }

        if (null === $version) {
            $version = InstalledVersions::isInstalled('contao/contao') ? InstalledVersions::getVersion('contao/contao') : null;
        }

        return $this->legacyEncoding = null === $version || version_compare($version, '6.0.0-dev', '<');
    }
}
