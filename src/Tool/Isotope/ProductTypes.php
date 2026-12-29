<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordFieldAdjusterInterface;

/**
 * The product types of Isotope: they decide which attributes products and
 * variants have and which of them are mandatory.
 */
class ProductTypes implements RecordFieldAdjusterInterface, ResetInterface
{
    /**
     * @var array<int, array<string, mixed>|null>
     */
    private array $types = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): array|null
    {
        if (!\array_key_exists($id, $this->types)) {
            $row = $this->connection->fetchAssociative('SELECT * FROM tl_iso_producttype WHERE id = ?', [$id]);
            $this->types[$id] = false === $row ? null : $row;
        }

        return $this->types[$id];
    }

    /**
     * The product types the user may choose, like in the back end form.
     *
     * @return array<int, string> ID => name
     */
    public function allowed(): array
    {
        $callback = $GLOBALS['TL_DCA'][IsotopeEntities::PRODUCT]['fields']['type']['options_callback'] ?? null;

        $options = match (true) {
            \is_array($callback) => System::importStatic($callback[0])->{$callback[1]}(),
            \is_callable($callback) => $callback(),
            default => [],
        };

        $types = [];

        foreach (\is_array($options) ? $options : [] as $id => $name) {
            $types[(int) $id] = (string) $name;
        }

        return $types;
    }

    /**
     * The product type of a product; variants use the type of their product.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    public function ofProduct(array $row): array|null
    {
        $type = (int) ($row['type'] ?? 0);

        if ((int) ($row['pid'] ?? 0) > 0) {
            $type = (int) $this->connection->fetchOne('SELECT type FROM tl_iso_product WHERE id = ?', [(int) $row['pid']]);
        }

        return $type > 0 ? $this->find($type) : null;
    }

    /**
     * The settings of the enabled attributes in back end order.
     *
     * @param array<string, mixed> $type
     *
     * @return array<string, array<string, mixed>>
     */
    public function attributes(array $type, bool $variant): array
    {
        if ($variant && !($type['variants'] ?? false)) {
            return [];
        }

        $config = StringUtil::deserialize($type[$variant ? 'variant_attributes' : 'attributes'] ?? null, true);
        $config = array_filter($config, static fn (mixed $attribute): bool => \is_array($attribute) && ($attribute['enabled'] ?? false));

        uasort($config, static fn (array $a, array $b): int => (int) ($a['position'] ?? 0) <=> (int) ($b['position'] ?? 0));

        return $config;
    }

    /**
     * The fields a variant can take from its product, like the options of the
     * "inherit" field in the back end.
     *
     * @param array<string, mixed> $type
     *
     * @return list<string>
     */
    public function inheritable(array $type): array
    {
        $options = $this->variantOptions();

        return array_values(array_filter(
            array_map('strval', array_keys($this->editable($type, true))),
            fn (string $name): bool => isset($this->attributes($type, false)[$name]) && !\in_array($name, ['price', 'published', 'start', 'stop', ...$options], true),
        ));
    }

    /**
     * The attributes that can be edited in products or variants of this type.
     *
     * @param array<string, mixed> $type
     *
     * @return array<string, array<string, mixed>>
     */
    public function editable(array $type, bool $variant): array
    {
        $options = $variant ? [] : $this->variantOptions();

        return array_filter(
            $this->attributes($type, $variant),
            static function (string $name) use ($variant, $options): bool {
                $field = $GLOBALS['TL_DCA'][IsotopeEntities::PRODUCT]['fields'][$name] ?? [];

                return isset($field['attributes']['legend'])
                    && (!empty($field['inputType']) || !empty($field['input_field_callback']))
                    && !\in_array($name, $options, true)
                    && !($variant && ($field['attributes']['inherit'] ?? false));
            },
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Attributes like the size that distinguish the variants.
     *
     * @return list<string>
     */
    private function variantOptions(): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn('SELECT field_name FROM tl_iso_attribute WHERE variant_option = 1'));
    }

    public function evalFor(string $table, string $field, array $row): array
    {
        if ('tl_iso_product' !== $table) {
            return [];
        }

        $type = $this->ofProduct($row);

        if (null === $type) {
            return [];
        }

        // Isotope shows the advanced prices in place of the price attribute
        $attribute = 'prices' === $field ? 'price' : $field;

        return match ($this->attributes($type, (int) ($row['pid'] ?? 0) > 0)[$attribute]['mandatory'] ?? null) {
            'yes' => ['mandatory' => true],
            'no' => ['mandatory' => false],
            default => [],
        };
    }

    public function reset(): void
    {
        $this->types = [];
    }
}
