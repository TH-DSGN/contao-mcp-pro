<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class ProductVariantCreateTool extends EntityCreateTool
{
    public function __construct(
        EntityServices $services,
        private readonly ProductTypes $types,
        private readonly ProductImages $images,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'product_variant_create';
    }

    public function getDescription(): string
    {
        return 'Adds a variant to a product, e.g. a size or colour. product_type_get lists the variant fields and the option values. Fields you do not pass are inherited from the product where possible. Stays unpublished unless "published" is true.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $product = $this->fetchParent((int) ($arguments['product_id'] ?? 0));
        $type = $this->types->ofProduct($product);

        if (null === $type || !($type['variants'] ?? false)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The product type of product %d has no variants.', (int) $product['id']), 'Variants are enabled in the product type in the back end.');
        }

        $fields = WriteSchema::fieldsArgument($arguments);

        // Without permission for this field nothing is inherited, like in the back end
        if (!isset($fields['inherit']) && $this->services->guard->canEditField(IsotopeEntities::PRODUCT, 'inherit')) {
            $fields['inherit'] = array_values(array_diff($this->types->inheritable($type), array_keys($fields)));
        }

        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        return $this->images
            ->with(
                $fields,
                [],
                $dryRun,
                fn (array $fields): array => WriteSchema::response($this->services->writer->create(IsotopeEntities::PRODUCT, ['pid' => (int) $product['id'], 'language' => ''], $fields, $context, $dryRun)),
            )
        ;
    }

    protected function fetchParent(int $id): array
    {
        $product = parent::fetchParent($id);

        if ((int) $product['pid'] > 0 || '' !== (string) $product['language']) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Record %d is a variant, not a product.', $id), 'Pass the ID of the product.');
        }

        return $product;
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::variant();
    }
}
