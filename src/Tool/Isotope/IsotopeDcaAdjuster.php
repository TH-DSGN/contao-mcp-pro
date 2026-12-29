<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use ThDsgn\ContaoMcpBundle\Security\DcaAdjusterInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\DcaSchema;

/**
 * The categories of a product are pages and stored in a relation table by a save
 * callback of Isotope. Prices have a storage format of their own.
 */
final class IsotopeDcaAdjuster implements DcaAdjusterInterface
{
    public function adjust(string $table): void
    {
        if ('tl_iso_product' !== $table || !\is_array($GLOBALS['TL_DCA'][$table]['fields']['pages'] ?? null)) {
            return;
        }

        $GLOBALS['TL_DCA'][$table]['fields']['pages'][DcaSchema::RELATION] = [
            'table' => 'tl_iso_product_category',
            'reference' => 'id',
            'reference_field' => 'product_id',
            'related_table' => 'tl_page',
            'related_field' => 'pid',
            'field' => 'id',
            'order' => 'product_sorting',
        ];

        $fields = &$GLOBALS['TL_DCA'][$table]['fields'];
        $fields['price']['eval']['mcpPresent'] = PriceFormat::present(...);
        $fields['price']['eval']['mcpInput'] = PriceFormat::toForm(...);
        $fields['prices']['eval']['mcpPresent'] = PriceFormat::presentRows(...);
        $fields['prices']['eval']['mcpInput'] = PriceFormat::rowsToForm(...);
    }
}
