<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

/**
 * Prices and taxes of an order. Isotope 3 stores them as JSON ("price_data") in
 * the items of the order and leaves the tax_free_* columns of new orders at 0.
 * The total of an order includes the taxes, whatever the shop displays.
 */
final class OrderPrice
{
    /**
     * @return list<array{label: string, rate: float, amount: string}>|null null if no tax data is stored
     */
    public static function taxes(mixed $priceData): array|null
    {
        $data = self::decode($priceData);

        if (null === $data || !\is_array($data['calculated_taxes'] ?? null)) {
            return null;
        }

        $taxes = [];

        foreach ($data['calculated_taxes'] as $tax) {
            if (!\is_array($tax)) {
                continue;
            }

            $taxes[] = [
                'label' => html_entity_decode((string) ($tax['label'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'rate' => (float) ($tax['tax_rate'] ?? 0),
                'amount' => self::format((float) ($tax['amount'] ?? 0)),
            ];
        }

        return $taxes;
    }

    /**
     * The order total without taxes, null if it is not known.
     *
     * @param mixed $total     total of the order
     * @param mixed $priceData price data of the item of the type "total"
     * @param mixed $legacyNet tax_free_total, only filled by Isotope 2
     */
    public static function netTotal(mixed $total, mixed $priceData, mixed $legacyNet): string|null
    {
        $taxes = self::taxes($priceData);

        if (null === $taxes) {
            return 0.0 !== (float) $legacyNet || 0.0 === (float) $total ? self::format((float) $legacyNet) : null;
        }

        // Rounded per tax rate, as the shop shows them
        return self::format((float) $total - array_sum(array_map('floatval', array_column($taxes, 'amount'))));
    }

    /**
     * "price" holds the price of all pieces.
     */
    public static function unitPrice(mixed $price, mixed $quantity, mixed $priceData): string
    {
        $data = self::decode($priceData);

        return self::format((float) ($data['unit_price'] ?? (float) $price / max(1, (int) $quantity)));
    }

    /**
     * @return list<float> the tax rates in percent
     */
    public static function rates(mixed $priceData): array
    {
        return array_column(self::taxes($priceData) ?? [], 'rate');
    }

    public static function format(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /**
     * @return array<mixed>|null
     */
    private static function decode(mixed $priceData): array|null
    {
        $data = \is_string($priceData) ? json_decode($priceData, true) : $priceData;

        return \is_array($data) ? $data : null;
    }
}
