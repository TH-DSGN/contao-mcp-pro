<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use ThDsgn\ContaoMcpBundle\Writer\FieldError;

/**
 * Prices as the tools show and accept them. Isotope stores {price, tax_class} and
 * the tiers as "minimum quantity => price", its forms use other keys.
 */
final class PriceFormat
{
    /**
     * @return array{price: string, tax_class: int|null}|null
     */
    public static function present(mixed $value): array|null
    {
        if (!\is_array($value)) {
            return null;
        }

        return ['price' => (string) ($value['price'] ?? '0.00'), 'tax_class' => self::id($value['tax_class'] ?? null)];
    }

    /**
     * A number, or {price, tax_class}. Without a tax class the current one is kept.
     *
     * @return array{value: string, unit: string}
     *
     * @throws FieldError
     */
    public static function toForm(mixed $input, mixed $current): array
    {
        $current = \is_array($current) ? $current : [];

        if (!\is_array($input)) {
            $input = ['price' => $input];
        }

        if ([] !== $unknown = array_diff(array_keys($input), ['price', 'tax_class'])) {
            throw new FieldError(\sprintf('Unknown key "%s". Expects a number or {"price": "19.90", "tax_class": id}.', (string) reset($unknown)));
        }

        return [
            'value' => self::number(\array_key_exists('price', $input) ? $input['price'] : $current['price'] ?? null),
            'unit' => self::reference('tax_class', \array_key_exists('tax_class', $input) ? $input['tax_class'] : $current['tax_class'] ?? null),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function presentRows(mixed $rows): array
    {
        $result = [];

        foreach (\is_array($rows) ? $rows : [] as $row) {
            if (!\is_array($row)) {
                continue;
            }

            $tiers = [];

            foreach (\is_array($row['price_tiers'] ?? null) ? $row['price_tiers'] : [] as $min => $price) {
                $tiers[] = ['min' => (int) $min, 'price' => (string) $price];
            }

            $result[] = [...$row, 'price_tiers' => $tiers, 'tax_class' => self::id($row['tax_class'] ?? null), 'rule' => self::id($row['rule'] ?? null)];
        }

        return $result;
    }

    /**
     * @throws FieldError
     */
    public static function rowsToForm(mixed $rows): mixed
    {
        if (!\is_array($rows)) {
            return $rows;
        }

        foreach ($rows as $i => $row) {
            if (!\is_array($row)) {
                continue;
            }

            $minimums = [];

            foreach (\is_array($row['price_tiers'] ?? null) ? $row['price_tiers'] : [] as $k => $tier) {
                if (!\is_array($tier)) {
                    throw new FieldError('"price_tiers" expects a list like [{"min": 1, "price": "19.90"}, {"min": 10, "price": "17.90"}].');
                }

                $min = (int) ($tier['min'] ?? 0);

                if ($min < 1 || \in_array($min, $minimums, true)) {
                    throw new FieldError('Each price tier needs a different minimum quantity of 1 or more.');
                }

                $minimums[] = $min;
                $rows[$i]['price_tiers'][$k] = ['min' => (string) $min, 'price' => self::number($tier['price'] ?? null)];
            }

            foreach (['tax_class', 'rule'] as $key) {
                if (\array_key_exists($key, $row)) {
                    $rows[$i][$key] = self::reference($key, $row[$key]);
                }
            }
        }

        return $rows;
    }

    /**
     * Isotope reads "1,234.50" as 1, so only plain numbers are accepted.
     *
     * @throws FieldError
     */
    private static function number(mixed $value): string
    {
        if (\is_float($value)) {
            $value = rtrim(rtrim(number_format($value, 8, '.', ''), '0'), '.');
        }

        if (!\is_scalar($value) || \is_bool($value) || 1 !== preg_match('/^\d+(\.\d+)?$/', (string) $value)) {
            throw new FieldError('A price must be a number of 0 or more with a decimal point, e.g. "19.90".');
        }

        return (string) $value;
    }

    /**
     * @throws FieldError
     */
    private static function reference(string $key, mixed $value): string
    {
        if (null === $value || '' === $value) {
            return '';
        }

        if (!\is_int($value) && !(\is_string($value) && ctype_digit($value))) {
            throw new FieldError(\sprintf('"%s" must be an ID or null.', $key));
        }

        return (string) $value;
    }

    private static function id(mixed $value): int|null
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
