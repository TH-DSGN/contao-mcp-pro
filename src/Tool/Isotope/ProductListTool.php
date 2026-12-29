<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ProductListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'product_list';
    }

    public function getDescription(): string
    {
        return 'Lists the products of the Isotope shop with SKU, price and status. Variants are not included, see product_variant_list. Prices are numbers without currency.';
    }

    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
        // Variants and translations have a parent product
        $qb->andWhere("pid = 0 AND language = ''");
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::product();
    }
}
