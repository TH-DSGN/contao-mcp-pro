<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;

final class ProductVariantListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'product_variant_list';
    }

    public function getDescription(): string
    {
        return 'Lists the variants of a product (product_id). An empty name or SKU may be inherited from the product, product_get shows the inherited fields and the options of a variant.';
    }

    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
        $qb->andWhere("pid > 0 AND language = ''");
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::variant();
    }
}
