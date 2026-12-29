<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\Config;
use Contao\DataContainer;
use Contao\Date;
use Contao\StringUtil;
use Contao\Validator;
use Contao\Widget;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Support\Relations;

/**
 * Validates one field value with the back end widget of the field (mandatory,
 * rgxp, maxlength, options, …) and converts it to the database value, like the
 * back end form does. JSON input is mapped to what the widget expects: ISO dates,
 * booleans for checkboxes, UUIDs or paths for files.
 */
class FieldProcessor
{
    /**
     * Widgets made of rows of other widgets => widget property with the row fields.
     */
    private const ROW_WIDGETS = ['rowWizard' => 'fields', 'multiColumnWizard' => 'columnFields'];

    /**
     * Widgets that take a comma-separated list of record IDs.
     */
    private const PICKERS = ['picker', 'nodePicker'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly InputEncoder $encoder,
        private readonly RequestStack $requestStack,
        private readonly Relations|null $relations = null,
    ) {
    }

    /**
     * Returns the database value and the raw request value (as the browser would post
     * it, for callbacks that read Input::post()).
     *
     * @param array<string, mixed> $config field configuration from the DCA
     *
     * @return array{0: mixed, 1: mixed}
     *
     * @throws FieldError
     */
    public function process(string $table, string $field, array $config, mixed $input, mixed $currentValue, DataContainer&WriterDataContainerInterface $dc): mixed
    {
        $widget = $this->widget($table, $field, $config, $currentValue, $dc);
        $rowProperty = self::ROW_WIDGETS[$config['inputType'] ?? ''] ?? null;

        if (null !== $rowProperty) {
            $rowFields = self::property($widget, $rowProperty);

            if (($config['eval']['mcpInput'] ?? null) instanceof \Closure) {
                $input = $config['eval']['mcpInput']($input, StringUtil::deserialize($currentValue));
            }

            $raw = $this->rowsToPost($config, \is_array($rowFields) ? $rowFields : [], $input, $currentValue);

            $this->validateRows($widget, $field, $raw);
        } else {
            $raw = $this->toPost($config, $input, $currentValue);

            if (\is_string($raw) && \in_array($config['inputType'] ?? null, self::PICKERS, true)) {
                $this->checkRelated($table, $field, $raw, $dc->recordId());
            }

            $post = $this->encoder->encode($widget, $raw);

            $widget->setInputCallback(static fn (): mixed => $post);
            $widget->validate();
        }

        if ($widget->hasErrors()) {
            throw new FieldError(self::plain($widget->getErrorsAsString(' ')).(null === $rowProperty ? '' : ' At least one row has an invalid or missing value.'));
        }

        $value = $widget->value;

        // Never replace rows with empty ones: unknown widgets may read their rows from
        // somewhere else than the submitted value
        if (\is_array($raw) && [] !== array_filter($raw, \is_array(...)) && self::hasContent($raw) && !self::hasContent($value)) {
            throw new FieldError('The form widget of this field did not accept the rows, nothing was saved. Edit this field in the back end.');
        }

        if (\is_array($value)) {
            ksort($value);

            $value = serialize($value);
        }

        $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];
        $rte = $eval['rte'] ?? null;

        if (\is_string($value) && '' !== $value && \is_string($rte) && str_starts_with($rte, 'tiny')) {
            $value = StringUtil::addBasePath(StringUtil::srcToInsertTag($value));
        }

        $rgxp = $eval['rgxp'] ?? null;

        if (null !== $value && '' !== $value && \in_array($rgxp, ['date', 'time', 'datim'], true)) {
            // Same as new Date($value, $format) in DC_Table::save(); the widget already
            // validated the format
            $date = \DateTimeImmutable::createFromFormat('!'.Date::getFormatFromRgxp($rgxp), (string) $value);
            $value = false === $date ? $value : $date->getTimestamp();
        }

        if (($eval['multiple'] ?? false) && isset($eval['csv']) && \is_string($eval['csv'])) {
            $value = implode($eval['csv'], StringUtil::deserialize($value, true));
        }

        return [$value, $raw];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws FieldError
     */
    public function widget(string $table, string $field, array $config, mixed $currentValue, DataContainer&WriterDataContainerInterface $dc): Widget
    {
        $class = $GLOBALS['BE_FFL'][$config['inputType'] ?? ''] ?? null;

        if (!\is_string($class) || !class_exists($class) || !is_a($class, Widget::class, true)) {
            throw new FieldError('This field has no form widget and cannot be edited.', true);
        }

        $dc->setField($field, $currentValue);

        $widget = new $class($class::getAttributesFromDca($config, $field, StringUtil::deserialize($currentValue), $field, $table, $dc));
        $widget->currentRecord = $dc->recordId();

        if (!$widget->submitInput()) {
            throw new FieldError('This field is read-only.', true);
        }

        return $widget;
    }

    /**
     * Maps a JSON value to the request value the widget expects.
     *
     * @param array<string, mixed> $config
     *
     * @throws FieldError
     */
    public function toPost(array $config, mixed $input, mixed $currentValue = null): mixed
    {
        $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];

        // Fields with a storage format of their own (eval.mcpInput, set by a DCA adjuster)
        if (($eval['mcpInput'] ?? null) instanceof \Closure) {
            $input = $eval['mcpInput']($input, StringUtil::deserialize($currentValue));
        }

        $multiple = (bool) ($eval['multiple'] ?? false);
        $inputType = $config['inputType'] ?? null;

        if (null === $input) {
            return $multiple && 'checkbox' === $inputType ? [] : '';
        }

        // Fields that store JSON (eval.mcpJson, set by a DCA adjuster) take objects
        if (($eval['mcpJson'] ?? false) && \is_array($input)) {
            return json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        if ('checkbox' === $inputType && !$multiple) {
            return \in_array($input, [true, 1, '1'], true) ? '1' : '';
        }

        $rgxp = $eval['rgxp'] ?? null;

        if (\in_array($rgxp, ['date', 'time', 'datim'], true) && !\is_array($input)) {
            return $this->formatDate($rgxp, $input);
        }

        if ('fileTree' === $inputType) {
            // A file as returned by the read tools: {uuid, path}
            $files = \is_array($input) && !isset($input['uuid']) ? array_values($input) : [$input];

            return [''] === $files ? '' : implode(',', array_map($this->fileUuid(...), $files));
        }

        if ('pageTree' === $inputType) {
            $ids = \is_array($input) ? array_values($input) : [$input];

            if ([''] === $ids) {
                return '';
            }

            foreach ($ids as $id) {
                if (!\is_int($id) && !(\is_string($id) && ctype_digit($id))) {
                    throw new FieldError('Expects page IDs (integers).');
                }
            }

            return implode(',', $ids);
        }

        if (\in_array($inputType, self::PICKERS, true)) {
            return $this->pickerIds($input, $multiple);
        }

        // codefog/tags-bundle: comma-separated tag IDs or names of new tags
        if ('cfgTags' === $inputType && \is_array($input)) {
            $input = array_map(self::relatedId(...), isset($input['id']) ? [$input] : $input);

            foreach ($input as $tag) {
                if (!\is_scalar($tag) || str_contains((string) $tag, ',')) {
                    throw new FieldError('Expects a list of tag IDs or new tag names without commas.');
                }
            }

            return implode(',', $input);
        }

        if ('inputUnit' === $inputType && !\is_array($input)) {
            $current = StringUtil::deserialize($currentValue, true);
            $unit = $current['unit'] ?? (\is_array($config['options'] ?? null) ? (string) reset($config['options']) : '');

            return ['value' => $this->scalar($input), 'unit' => $unit];
        }

        if (\is_array($input)) {
            return array_map(fn (mixed $value): mixed => \is_array($value) ? $this->toPost(['inputType' => 'text'], $value) : $this->scalar($value), $input);
        }

        return $this->scalar($input);
    }

    /**
     * Maps a list of rows to the request value of a row widget. The widgets of the
     * row fields read their values from it, like in the back end form.
     *
     * @param array<string, mixed> $config
     * @param array<mixed>         $rowFields field configurations of one row
     *
     * @return array<mixed>
     *
     * @throws FieldError
     */
    public function rowsToPost(array $config, array $rowFields, mixed $input, mixed $currentValue = null): array
    {
        if (null === $input || '' === $input) {
            $input = [];
        }

        if (!\is_array($input) || !array_is_list($input)) {
            throw new FieldError(\sprintf('Expects a list of rows, each an object with these fields: %s.', implode(', ', array_keys($rowFields))));
        }

        if ([] === $rowFields) {
            throw new FieldError('The fields of the rows are unknown, edit this field in the back end.');
        }

        $eval = \is_array($config['eval'] ?? null) ? $config['eval'] : [];
        $current = array_values(array_filter(StringUtil::deserialize($currentValue, true), \is_array(...)));
        $hasEnable = 'rowWizard' === ($config['inputType'] ?? null) && \in_array('enable', (array) ($eval['actions'] ?? []), true);
        $post = [];

        foreach ($input as $i => $row) {
            // eval.flatArray: rows with a single field are stored as a list of values
            if (!\is_array($row) && ($eval['flatArray'] ?? false) && 1 === \count($rowFields)) {
                $row = [array_key_first($rowFields) => $row];
            }

            if (!\is_array($row) || ([] !== $row && array_is_list($row))) {
                throw new FieldError(\sprintf('Row %d must be an object with these fields: %s.', $i + 1, implode(', ', array_keys($rowFields))));
            }

            foreach (array_keys($row) as $key) {
                // Stored rows may have additional keys, which the back end form drops
                if (!isset($rowFields[$key]) && !($hasEnable && 'enable' === $key) && [] === array_filter($current, static fn (array $stored): bool => \array_key_exists($key, $stored))) {
                    throw new FieldError(\sprintf('Unknown field "%s" in row %d. Available fields: %s.', $key, $i + 1, implode(', ', array_keys($rowFields))));
                }
            }

            $post[$i] = [];

            foreach ($rowFields as $key => $rowConfig) {
                $rowConfig = \is_array($rowConfig) ? $rowConfig : [];
                $nested = self::ROW_WIDGETS[$rowConfig['inputType'] ?? ''] ?? null;
                $value = $row[$key] ?? null;

                try {
                    if (null === $nested) {
                        $post[$i][$key] = $this->toPost($rowConfig, $value, $current[$i][$key] ?? null);
                    } else {
                        $nestedFields = $rowConfig[$nested] ?? $rowConfig['eval'][$nested] ?? null;
                        $post[$i][$key] = $this->rowsToPost($rowConfig, \is_array($nestedFields) ? $nestedFields : [], $value, $current[$i][$key] ?? null);
                    }
                } catch (FieldError $e) {
                    throw new FieldError(\sprintf('Row %d, "%s": %s', $i + 1, $key, $e->getMessage()));
                }
            }

            if ($hasEnable) {
                $post[$i]['enable'] = $row['enable'] ?? $current[$i]['enable'] ?? false ? '1' : '';
            }
        }

        if ('rowWizard' === ($config['inputType'] ?? null)) {
            $post['_rows'] = array_keys($post);
        }

        return $post;
    }

    /**
     * Row widgets create a widget per row and field, which read the request
     * themselves. They get their own request, so that nothing is left behind for
     * other fields.
     *
     * @param array<mixed> $post
     */
    private function validateRows(Widget $widget, string $field, array $post): void
    {
        $current = $this->requestStack->getCurrentRequest();
        $values = [...($current?->request->all() ?? []), $field => $post];

        $request = $current?->duplicate(null, $values) ?? new Request([], $values);
        $request->setMethod('POST');
        $request->attributes->set('_scope', 'backend');

        $this->requestStack->push($request);

        try {
            $widget->validate();
        } finally {
            $this->requestStack->pop();
        }
    }

    /**
     * @throws FieldError
     */
    private function pickerIds(mixed $input, bool $multiple): string
    {
        $ids = match (true) {
            \is_array($input) => array_map(self::relatedId(...), isset($input['id']) ? [$input] : array_values($input)),
            \is_string($input) => '' === trim($input) ? [] : array_map(trim(...), explode(',', $input)),
            default => [$input],
        };

        foreach ($ids as $id) {
            if (!\is_int($id) && !(\is_string($id) && ctype_digit($id))) {
                throw new FieldError('Expects record IDs (integers).');
            }
        }

        if (!$multiple && \count($ids) > 1) {
            throw new FieldError('Expects a single record ID.');
        }

        return implode(',', $ids);
    }

    /**
     * Newly related records must exist and be visible to the user, like in the picker.
     *
     * @throws FieldError
     */
    private function checkRelated(string $table, string $field, string $ids, int $recordId): void
    {
        $relation = $this->relations?->relation($table, $field);

        if (null === $relation || '' === $ids || 'id' !== $relation['reference'] || 'id' !== $relation['field']) {
            return;
        }

        $new = array_diff(explode(',', $ids), $this->relations->values($table, $field, ['id' => $recordId]));

        if ([] === $new) {
            return;
        }

        $this->guard->loadDca($relation['related_table']);

        foreach ($new as $id) {
            $row = $this->connection->fetchAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->connection->quoteIdentifier($relation['related_table'])), [(int) $id]);

            if (false === $row || !$this->guard->canRead($relation['related_table'], $row)) {
                throw new FieldError(\sprintf('Record %d of "%s" does not exist or is not visible to you.', (int) $id, $relation['related_table']));
            }
        }
    }

    /**
     * Related records are read as {id, title}; accept them like that as well.
     */
    private static function relatedId(mixed $value): mixed
    {
        return \is_array($value) && isset($value['id']) ? $value['id'] : $value;
    }

    /**
     * Widget::__get() is documented as string, but returns the configured value.
     */
    private static function property(Widget $widget, string $name): mixed
    {
        return $widget->__get($name);
    }

    private static function hasContent(mixed $value): bool
    {
        if (\is_array($value)) {
            foreach ($value as $key => $item) {
                if ('_rows' !== $key && self::hasContent($item)) {
                    return true;
                }
            }

            return false;
        }

        return \is_scalar($value) && !\in_array(trim((string) $value), ['', '0'], true);
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            null === $value => '',
            true === $value => '1',
            false === $value => '',
            \is_scalar($value) => (string) $value,
            default => throw new FieldError('Expects a scalar value.'),
        };
    }

    /**
     * @throws FieldError
     */
    private function formatDate(string $rgxp, mixed $input): string
    {
        if ('' === $input) {
            return '';
        }

        // Rows contain dates as stored: a timestamp or text in the configured format
        if (\is_string($input) && preg_match('/^\d{9,}$/', $input)) {
            $input = (int) $input;
        } elseif (\is_string($input) && !preg_match('/^\d{4}-\d{2}-\d{2}/', $input)) {
            $date = \DateTimeImmutable::createFromFormat('!'.Config::get($rgxp.'Format'), $input);

            if (false !== $date && false === \DateTimeImmutable::getLastErrors()) {
                return $input;
            }
        }

        if (\is_int($input)) {
            $timestamp = $input;
        } elseif (\is_string($input)) {
            try {
                $timestamp = 'time' === $rgxp && preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $input)
                    ? (new \DateTimeImmutable('1970-01-01 '.$input))->getTimestamp()
                    : (new \DateTimeImmutable($input))->getTimestamp();
            } catch (\Exception) {
                throw new FieldError('Expects an ISO 8601 date, e.g. "2026-12-31" or "2026-12-31T18:00:00+01:00".');
            }
        } else {
            throw new FieldError('Expects an ISO 8601 date string.');
        }

        return Date::parse((string) Config::get($rgxp.'Format'), $timestamp);
    }

    /**
     * Resolves a UUID or path to a UUID string of a file the user may access.
     *
     * @throws FieldError
     */
    private function fileUuid(mixed $file): string
    {
        if (\is_array($file)) {
            $file = $file['uuid'] ?? null;
        }

        if (!\is_string($file) || '' === trim($file)) {
            throw new FieldError('Expects a file UUID or path.');
        }

        $file = trim($file);

        $row = Validator::isStringUuid($file)
            ? $this->connection->fetchAssociative('SELECT uuid, path FROM tl_files WHERE uuid = ?', [StringUtil::uuidToBin($file)])
            : $this->connection->fetchAssociative('SELECT uuid, path FROM tl_files WHERE path = ?', [trim($file, '/')]);

        if (false === $row || !$this->guard->canAccessPath((string) $row['path'])) {
            throw new FieldError(\sprintf('The file "%s" does not exist or is not visible to you.', $file));
        }

        return StringUtil::binToUuid((string) $row['uuid']);
    }

    private static function plain(string $message): string
    {
        return trim(html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
