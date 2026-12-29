<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class ProductTypeListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly PermissionGuard $guard,
        private readonly Extensions $extensions,
        private readonly ProductTypes $types,
    ) {
    }

    public function getName(): string
    {
        return 'product_type_list';
    }

    public function getDescription(): string
    {
        return 'Lists the Isotope product types you may use and the tax classes for prices. A product type decides which fields a product has: call product_type_get before product_create.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List product types', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => IsotopeEntities::BUNDLE, 'package' => IsotopeEntities::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->extensions->require(IsotopeEntities::BUNDLE, IsotopeEntities::PACKAGE);

        $this->guard->loadDca(IsotopeEntities::PRODUCT);
        $this->guard->denyUnlessModule(IsotopeEntities::MODULE);

        $items = [];

        foreach (array_keys($this->types->allowed()) as $id) {
            $type = $this->types->find($id);

            if (null !== $type) {
                $items[] = [
                    'id' => $id,
                    'name' => (string) $type['name'],
                    'description' => (string) ($type['description'] ?? ''),
                    'variants' => (bool) $type['variants'],
                    'advanced_prices' => (bool) $type['prices'],
                    'default' => (bool) $type['fallback'],
                ];
            }
        }

        $taxClasses = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'default' => (bool) $row['fallback']],
            $this->connection->fetchAllAssociative('SELECT id, name, fallback FROM tl_iso_tax_class ORDER BY name'),
        );

        return ['items' => $items, 'count' => \count($items), 'tax_classes' => $taxClasses, '_untrusted_fields' => ['name', 'description']];
    }
}
