<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;

/**
 * Products of isotope/isotope-core 3. Variants and translations are stored in the
 * same table.
 */
final class IsotopeEntities
{
    public const BUNDLE = 'IsotopeBundle';

    public const PACKAGE = 'isotope/isotope-core';

    public const MODULE = 'iso_products';

    public const PRODUCT = 'tl_iso_product';

    public const TYPE = 'tl_iso_producttype';

    private const FIELDS = [
        'name' => ['type' => 'string', 'description' => 'Product name.'],
        'sku' => ['type' => 'string', 'description' => 'Article number, must be unique.'],
        'alias' => ['type' => 'string', 'description' => 'URL alias; generated if omitted.'],
        'teaser' => ['type' => 'string', 'description' => 'Short text for lists. Plain text: the shop shows HTML tags as text.'],
        'description' => ['type' => 'string', 'description' => 'Description (HTML).'],
        'pages' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Categories of the product: page IDs. Replaces the current categories.'],
        'price' => ['description' => 'Price as "19.90" or {"price": "19.90", "tax_class": id}. Only for product types without advanced prices.'],
        'prices' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Only for product types with advanced prices: [{"price_tiers": [{"min": 1, "price": "19.90"}, {"min": 10, "price": "17.90"}], "tax_class": id}]. Replaces all prices.'],
        'images' => ['type' => 'array', 'description' => 'All images in order: a path below files/ or a UUID, or {"src": path, "alt": text, "desc": text, "link": URL}. Files are copied into the shop. Keep existing images by passing them as returned by product_get.'],
        'published' => ['type' => 'boolean', 'description' => 'New products stay unpublished unless this is true.'],
    ];

    public static function product(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::PRODUCT,
            label: 'product',
            module: self::MODULE,
            listTool: 'product_list',
            getTool: 'product_get',
            listColumns: ['name' => 'name', 'sku' => 'sku', 'type' => 'type', 'price' => 'price', 'prices' => 'prices', 'published' => 'published'],
            searchColumns: ['name', 'sku', 'alias'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            filters: [
                'type' => EntityFilter::equals('type', ['type' => 'integer', 'minimum' => 1, 'description' => 'Product type ID (product_type_list).']),
                'published' => EntityFilter::boolean('published'),
                'page_id' => new EntityFilter(
                    ['type' => 'integer', 'minimum' => 1, 'description' => 'Only products in this category (page ID).'],
                    static function (QueryBuilder $qb, mixed $value, string $param): void {
                        $qb->andWhere(\sprintf('id IN (SELECT product_id FROM tl_iso_product_category WHERE pid = :%s)', $param))->setParameter($param, (int) $value);
                    },
                ),
            ],
            orderBy: [['name', 'ASC'], ['id', 'ASC']],
            fieldSchema: self::FIELDS,
        );
    }

    public static function variant(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::PRODUCT,
            label: 'variant',
            module: self::MODULE,
            listTool: 'product_variant_list',
            getTool: 'product_get',
            listColumns: ['sku' => 'sku', 'name' => 'name', 'price' => 'price', 'prices' => 'prices', 'published' => 'published'],
            searchColumns: ['name', 'sku'],
            bundle: self::BUNDLE,
            package: self::PACKAGE,
            parentTable: self::PRODUCT,
            parentArgument: 'product_id',
            parentLabel: 'product',
            parentListTool: 'product_list',
            filters: ['published' => EntityFilter::boolean('published')],
            fieldSchema: array_diff_key(self::FIELDS, ['pages' => true]),
        );
    }
}
