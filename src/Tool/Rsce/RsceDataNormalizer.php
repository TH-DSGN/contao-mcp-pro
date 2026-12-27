<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Rsce;

use Contao\FilesModel;
use Contao\PageModel;
use Contao\StringUtil;
use Contao\Validator;
use ThDsgn\ContaoMcpBundle\Writer\InputEncoder;

/**
 * Checks RSCE data against the field configuration of the element type and brings it
 * into the form RSCE's back end form stores: strings, "1" for checkboxes, file UUIDs as
 * text, page IDs as strings, lists as arrays of objects. Fields with several values are
 * strings, too: Contao serializes them before RSCE's save callback.
 */
final class RsceDataNormalizer
{
    public function __construct(private readonly InputEncoder $encoder)
    {
    }

    /**
     * Input types that only structure the back end form and hold no data.
     */
    private const LAYOUT_TYPES = ['group', 'rsce_group_start', 'rsce_list_start', 'rsce_list_stop', 'rsce_list_item_start', 'rsce_list_item_stop', 'explanation', self::STANDARD_FIELD];

    /**
     * Input type of fields that are tl_content columns, not part of rsce_data.
     */
    private const STANDARD_FIELD = 'standardField';

    /**
     * @param array<string, mixed> $fields field configuration of the type
     * @param array<mixed>         $data
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException with all problems
     */
    public function normalize(array $fields, array $data): array
    {
        $errors = [];
        $result = $this->object($fields, $data, '', $errors);

        if ([] !== $errors) {
            throw new \InvalidArgumentException(implode(' ', $errors));
        }

        return $result;
    }

    /**
     * The data of a new element: empty lists, nothing else (like RSCE).
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public function emptyData(array $fields): array
    {
        $data = [];

        foreach ($fields as $name => $config) {
            if (\is_array($config) && 'list' === ($config['inputType'] ?? null)) {
                $data[$name] = [];
            }
        }

        return $data;
    }

    /**
     * Brings array values of stored data into the serialized form of the back end
     * form (versions before stored them as JSON arrays). Everything else is kept.
     *
     * @param array<string, mixed> $fields
     * @param array<mixed>         $data
     *
     * @return array<mixed>
     */
    public function repair(array $fields, array $data): array
    {
        foreach ($data as $name => $value) {
            $config = $fields[$name] ?? null;

            if (!\is_array($value) || !\is_array($config) || !isset($config['inputType']) || \in_array($config['inputType'], self::LAYOUT_TYPES, true)) {
                continue;
            }

            if ('list' !== $config['inputType']) {
                $data[$name] = [] === $value ? '' : $this->serialize(\is_array($config['eval'] ?? null) ? $config['eval'] : [], $value);

                continue;
            }

            foreach ($value as $i => $item) {
                if (\is_array($item)) {
                    $data[$name][$i] = $this->repair(\is_array($config['fields'] ?? null) ? $config['fields'] : [], $item);
                }
            }
        }

        return $data;
    }

    /**
     * Data fields of a configuration, for the description of a type.
     *
     * @param array<string, mixed> $fields
     *
     * @return list<array<string, mixed>>
     */
    public function describe(array $fields): array
    {
        $result = [];

        foreach ($fields as $name => $config) {
            if (!\is_array($config) || \in_array($config['inputType'] ?? null, self::LAYOUT_TYPES, true) || !isset($config['inputType'])) {
                continue;
            }

            $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];

            $field = [
                'name' => $name,
                'type' => (string) $config['inputType'],
                'label' => RsceConfig::label($config['label'] ?? null, $name),
            ];

            if (\is_array($config['label'] ?? null) && \is_string($config['label'][1] ?? null) && '' !== $config['label'][1]) {
                $field['help'] = $config['label'][1];
            }

            if ($eval['mandatory'] ?? false) {
                $field['mandatory'] = true;
            }

            if ($eval['multiple'] ?? false) {
                $field['multiple'] = true;
            }

            foreach (['maxlength', 'rgxp', 'extensions'] as $key) {
                if (isset($eval[$key]) && '' !== $eval[$key]) {
                    $field[$key] = $eval[$key];
                }
            }

            if (\in_array($config['inputType'], ['text', 'textarea'], true)) {
                $field['html'] = InputEncoder::attributesFromEval($eval)['allowHtml'];
            }

            if ([] !== ($options = $this->options($config))) {
                // Keys 0, 1, 2 … would become a JSON list without the values
                $field['options'] = array_is_list($options) ? (object) $options : $options;
            }

            if ('list' === $config['inputType']) {
                $field['min_items'] = (int) ($config['minItems'] ?? 0);
                $field['max_items'] = isset($config['maxItems']) ? (int) $config['maxItems'] : null;
                $field['fields'] = $this->describe(\is_array($config['fields'] ?? null) ? $config['fields'] : []);
            }

            $result[] = $field;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<mixed>         $data
     * @param list<string>         $errors
     *
     * @return array<string, mixed>
     */
    private function object(array $fields, array $data, string $path, array &$errors): array
    {
        $result = [];

        foreach (array_keys($data) as $key) {
            $config = $fields[$key] ?? null;

            if (\is_string($key) && '' === $path && \is_array($config) && self::STANDARD_FIELD === ($config['inputType'] ?? null)) {
                $errors[] = \sprintf('%s: is a field of the element itself (standard_fields of rsce_type_get), pass it next to rsce_data instead of inside it.', $key);
            } elseif (!\is_string($key) || !\is_array($config) || !isset($config['inputType']) || \in_array($config['inputType'], self::LAYOUT_TYPES, true)) {
                $errors[] = \sprintf('%s: unknown field (see rsce_type_get).', $path.$key);
            }
        }

        foreach ($fields as $name => $config) {
            if (!\is_array($config) || !isset($config['inputType']) || \in_array($config['inputType'], self::LAYOUT_TYPES, true)) {
                continue;
            }

            $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];
            $value = $this->unserialize($config, $eval, $data[$name] ?? null);

            if ($this->isEmpty($value)) {
                if (($eval['mandatory'] ?? false) || ('list' === $config['inputType'] && ($config['minItems'] ?? 0) > 0)) {
                    $errors[] = \sprintf('%s: required.', $path.$name);
                }

                if ('list' === $config['inputType']) {
                    // RSCE stores empty lists as empty arrays
                    $result[$name] = [];
                }

                continue;
            }

            $value = $this->value($config, $eval, $value, $path.$name, $errors);
            $result[$name] = \is_array($value) && 'list' !== $config['inputType'] ? $this->serialize($eval, $value) : $value;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $eval
     * @param list<string>         $errors
     */
    private function value(array $config, array $eval, mixed $value, string $path, array &$errors): mixed
    {
        $multiple = (bool) ($eval['multiple'] ?? false);

        switch ($config['inputType']) {
            case 'list':
                if (!\is_array($value) || !array_is_list($value)) {
                    $errors[] = \sprintf('%s: expects a list of objects.', $path);

                    return [];
                }

                $min = (int) ($config['minItems'] ?? 0);
                $max = isset($config['maxItems']) ? (int) $config['maxItems'] : null;

                if (\count($value) < $min || (null !== $max && \count($value) > $max)) {
                    $errors[] = \sprintf('%s: expects %d to %s items, got %d.', $path, $min, null === $max ? 'any number of' : (string) $max, \count($value));
                }

                $items = [];

                foreach ($value as $i => $item) {
                    if (!\is_array($item)) {
                        $errors[] = \sprintf('%s[%d]: expects an object.', $path, $i);

                        continue;
                    }

                    $items[] = $this->object(\is_array($config['fields'] ?? null) ? $config['fields'] : [], $item, \sprintf('%s[%d].', $path, $i), $errors);
                }

                return $items;

            case 'checkbox':
                // Without "multiple" the back end form shows one checkbox with the value 1
                if (!$multiple) {
                    return \in_array($value, [true, 1, '1'], true) ? '1' : '';
                }

                return $this->choice($config, $value, true, $path, $errors);

            case 'select':
            case 'radio':
                return $this->choice($config, $value, $multiple, $path, $errors);

            case 'fileTree':
            case 'fineUploader':
                return $this->files($value, $multiple, $path, $errors);

            case 'pageTree':
                return $this->pages($value, $multiple, $path, $errors);

            case 'text':
            case 'textarea':
                if ($multiple && \is_array($value)) {
                    $single = ['eval' => ['multiple' => false] + $eval] + $config;

                    return array_map(fn (mixed $item): mixed => $this->isEmpty($item) ? '' : $this->value($single, $single['eval'], $item, $path, $errors), $value);
                }

                if (!\is_scalar($value)) {
                    $errors[] = \sprintf('%s: expects text.', $path);

                    return '';
                }

                $text = (string) $value;
                $flags = InputEncoder::attributesFromEval($eval);

                if (isset($eval['maxlength']) && mb_strlen($flags['allowHtml'] ? $text : InputEncoder::decode($text)) > (int) $eval['maxlength']) {
                    $errors[] = \sprintf('%s: at most %d characters.', $path, (int) $eval['maxlength']);
                }

                $rgxp = $eval['rgxp'] ?? null;

                $valid = match ($rgxp) {
                    'email' => Validator::isEmail($text),
                    'url' => Validator::isUrl($text),
                    'digit' => Validator::isNumeric($text),
                    'natural' => Validator::isNatural($text),
                    default => true,
                };

                if (!$valid) {
                    $errors[] = \sprintf('%s: not a valid %s.', $path, (string) $rgxp);
                }

                // Stored like the back end form stores it (sanitized HTML or encoded text)
                return $this->encoder->encodeValue($text, $flags['allowHtml'], $flags['preserveTags'], $flags['decodeEntities']);

            default:
                // Other widgets (e.g. inputUnit, imageSize) are not checked
                return $value;
        }
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string>         $errors
     *
     * @return string|list<string>
     */
    private function choice(array $config, mixed $value, bool $multiple, string $path, array &$errors): array|string
    {
        // PHP turns numeric keys into integers, e.g. "0" into 0
        $allowed = array_map(strval(...), array_keys($this->options($config)));
        $values = \is_array($value) ? array_values($value) : [$value];

        if (!$multiple && \count($values) > 1) {
            $errors[] = \sprintf('%s: only one value allowed.', $path);
        }

        $result = [];

        foreach ($values as $item) {
            $item = \is_scalar($item) ? (string) $item : '';

            // Options from a callback are not known here; RSCE validates them in the back end
            if ([] !== $allowed && !\in_array($item, $allowed, true)) {
                $errors[] = \sprintf('%s: "%s" is not one of %s.', $path, $item, implode(', ', $allowed));
            }

            $result[] = $item;
        }

        return $multiple ? $result : ($result[0] ?? '');
    }

    /**
     * @param list<string> $errors
     *
     * @return string|list<string>
     */
    private function files(mixed $value, bool $multiple, string $path, array &$errors): array|string
    {
        $result = [];

        foreach (\is_array($value) ? array_values($value) : [$value] as $item) {
            $item = \is_scalar($item) ? (string) $item : '';
            $model = Validator::isStringUuid($item) ? FilesModel::findByUuid($item) : FilesModel::findByPath($item);

            if (null === $model) {
                $errors[] = \sprintf('%s: file "%s" not found (pass a path like files/... or a UUID).', $path, $item);

                continue;
            }

            $result[] = StringUtil::binToUuid((string) $model->uuid);
        }

        return $multiple ? $result : ($result[0] ?? '');
    }

    /**
     * @param list<string> $errors
     *
     * @return string|list<string>
     */
    private function pages(mixed $value, bool $multiple, string $path, array &$errors): array|string
    {
        $result = [];

        foreach (\is_array($value) ? array_values($value) : [$value] as $item) {
            if (!\is_int($item) && !(\is_string($item) && ctype_digit($item))) {
                $errors[] = \sprintf('%s: expects page IDs.', $path);

                continue;
            }

            if (null === PageModel::findById((int) $item)) {
                $errors[] = \sprintf('%s: page %d not found.', $path, (int) $item);

                continue;
            }

            $result[] = (string) (int) $item;
        }

        return $multiple ? $result : ($result[0] ?? '');
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<int|string, string> value => label
     */
    private function options(array $config): array
    {
        $options = $config['options'] ?? null;

        if (!\is_array($options)) {
            return [];
        }

        $reference = \is_array($config['reference'] ?? null) ? $config['reference'] : [];
        $isList = array_is_list($options) && !($config['eval']['isAssociative'] ?? false);
        $result = [];

        foreach ($options as $key => $label) {
            // Option groups: "Group" => [value => label]
            if (\is_array($label) && !$isList) {
                foreach ($label as $k => $l) {
                    $result[(string) $k] = RsceConfig::label($l, (string) $k);
                }

                continue;
            }

            $value = $isList ? (string) $label : (string) $key;
            $result[$value] = RsceConfig::label($reference[$value] ?? ($isList ? $label : $label), $value);
        }

        return $result;
    }

    /**
     * Accepts the stored form (serialized or with the separator of eval.csv) of a
     * field with several values as input.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $eval
     */
    private function unserialize(array $config, array $eval, mixed $value): mixed
    {
        $multiple = (bool) ($eval['multiple'] ?? false);

        if (!\is_string($value) || 'list' === $config['inputType'] || (!$multiple && \in_array($config['inputType'], ['text', 'textarea'], true))) {
            return $value;
        }

        if (str_starts_with($value, 'a:')) {
            $value = @StringUtil::deserialize($value);
        } elseif ($multiple && '' !== $value && null !== ($separator = $this->separator($eval))) {
            $value = StringUtil::trimsplit($separator, $value);
        }

        // Nothing selected
        return [''] === $value ? [] : $value;
    }

    /**
     * Like DC_Table: a serialized array, or a separated list with eval.csv.
     *
     * @param array<string, mixed> $eval
     * @param array<mixed>         $value
     */
    private function serialize(array $eval, array $value): string
    {
        $value = $this->strings($value);

        if (($eval['multiple'] ?? false) && null !== ($separator = $this->separator($eval))) {
            return implode($separator, array_filter($value, \is_string(...)));
        }

        ksort($value);

        return serialize($value);
    }

    /**
     * @param array<string, mixed> $eval
     */
    private function separator(array $eval): string|null
    {
        $separator = $eval['csv'] ?? null;

        return \is_string($separator) && '' !== $separator ? $separator : null;
    }

    /**
     * Widgets return strings.
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private function strings(array $value): array
    {
        return array_map(
            fn (mixed $item): array|string => match (true) {
                \is_array($item) => $this->strings($item),
                \is_scalar($item) => (string) $item,
                default => '',
            },
            $value,
        );
    }

    private function isEmpty(mixed $value): bool
    {
        return null === $value || '' === $value || [] === $value || false === $value;
    }
}
