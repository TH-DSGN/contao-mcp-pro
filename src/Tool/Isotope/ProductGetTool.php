<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;

final class ProductGetTool extends EntityGetTool
{
    public function __construct(
        EntityServices $services,
        private readonly ProductTypes $types,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'product_get';
    }

    public function getDescription(): string
    {
        return 'Returns a product or a variant with all fields of its product type: texts, categories ("pages"), prices and images. For variants "inherit" lists the fields taken from the product. product_type_get explains the fields.';
    }

    protected function isVisible(array $row): bool
    {
        return '' === (string) ($row['language'] ?? '');
    }

    protected function extra(array $row): array
    {
        $type = $this->types->ofProduct($row);

        return [
            'product_type' => null === $type ? null : ['id' => (int) $type['id'], 'name' => (string) $type['name']],
            'variant_count' => (int) $this->services->connection->fetchOne("SELECT COUNT(*) FROM tl_iso_product WHERE pid = ? AND language = ''", [(int) $row['id']]),
        ];
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::product();
    }
}
