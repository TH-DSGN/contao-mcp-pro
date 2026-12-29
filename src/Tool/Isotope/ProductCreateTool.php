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

final class ProductCreateTool extends EntityCreateTool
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
        return 'product_create';
    }

    public function getDescription(): string
    {
        return 'Creates a product of a product type (product_type_list, product_type_get shows its fields). Stays unpublished unless "published" is true. Add variants with product_variant_create.';
    }

    public function getInputSchema(): array
    {
        $schema = parent::getInputSchema();
        $schema['properties'] = ['type_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the product type (see product_type_list).'], ...$schema['properties']];
        $schema['required'] = ['type_id', 'fields'];

        return $schema;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $id = (int) ($arguments['type_id'] ?? 0);

        if (!isset($this->types->allowed()[$id])) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Product type %d does not exist or is not allowed for you.', $id), 'Call product_type_list to see the product types you can use.');
        }

        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        return $this->images
            ->with(
                WriteSchema::fieldsArgument($arguments),
                [],
                $dryRun,
                fn (array $fields): array => WriteSchema::response($this->services->writer->create(IsotopeEntities::PRODUCT, ['pid' => 0, 'type' => $id, 'language' => ''], $fields, $context, $dryRun)),
            )
        ;
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::product();
    }
}
