<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use Contao\Config;
use Contao\Date;
use Contao\StringUtil;
use Contao\Validator;
use Contao\Widget;
use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;

/**
 * Validates one field value with the back end widget of the field (mandatory,
 * rgxp, maxlength, options, …) and converts it to the database value, like the
 * back end form does. JSON input is mapped to what the widget expects: ISO dates,
 * booleans for checkboxes, UUIDs or paths for files.
 */
class FieldProcessor
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly InputEncoder $encoder,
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
    public function process(string $table, string $field, array $config, mixed $input, mixed $currentValue, McpDataContainer $dc): mixed
    {
        $widget = $this->widget($table, $field, $config, $currentValue, $dc);
        $raw = $this->toPost($config, $input, $currentValue);
        $post = $this->encoder->encode($widget, $raw);

        $widget->setInputCallback(static fn (): mixed => $post);
        $widget->validate();

        if ($widget->hasErrors()) {
            throw new FieldError(self::plain($widget->getErrorsAsString(' ')));
        }

        $value = $widget->value;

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
    public function widget(string $table, string $field, array $config, mixed $currentValue, McpDataContainer $dc): Widget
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
            return implode(',', array_map($this->fileUuid(...), \is_array($input) ? array_values($input) : [$input]));
        }

        if ('pageTree' === $inputType) {
            $ids = \is_array($input) ? array_values($input) : [$input];

            foreach ($ids as $id) {
                if (!\is_int($id) && !(\is_string($id) && ctype_digit($id))) {
                    throw new FieldError('Expects page IDs (integers).');
                }
            }

            return implode(',', $ids);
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
