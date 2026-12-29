<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class ProductTypeGetTool implements ExtensionToolInterface
{
    private const MAX_OPTIONS = 100;

    public function __construct(
        private readonly PermissionGuard $guard,
        private readonly Extensions $extensions,
        private readonly ProductTypes $types,
    ) {
    }

    public function getName(): string
    {
        return 'product_type_get';
    }

    public function getDescription(): string
    {
        return 'Returns the fields of an Isotope product type for products and variants: label, input type, whether they are mandatory, and the values of select fields. Use the field names in product_create, product_update and product_variant_create.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Product type ID (product_type_list).']],
            'required' => ['id'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get product type', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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

        $id = (int) ($arguments['id'] ?? 0);
        $type = isset($this->types->allowed()[$id]) ? $this->types->find($id) : null;

        if (null === $type) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Product type %d does not exist or is not allowed for you.', $id), 'Call product_type_list to see the product types you can use.');
        }

        return [
            'id' => $id,
            'name' => (string) $type['name'],
            'variants' => (bool) $type['variants'],
            'advanced_prices' => (bool) $type['prices'],
            'product_fields' => $this->fields($type, false),
            'variant_fields' => $this->fields($type, true),
            'inheritable_fields' => (bool) $type['variants'] ? $this->types->inheritable($type) : [],
            '_untrusted_fields' => ['name', 'product_fields', 'variant_fields'],
        ];
    }

    /**
     * @param array<string, mixed> $type
     *
     * @return list<array<string, mixed>>
     */
    private function fields(array $type, bool $variant): array
    {
        $fields = [];

        foreach ($this->types->editable($type, $variant) as $name => $settings) {
            $name = 'price' === $name && $type['prices'] ? 'prices' : $name;
            $config = $GLOBALS['TL_DCA'][IsotopeEntities::PRODUCT]['fields'][$name] ?? [];

            $field = [
                'name' => $name,
                'label' => (string) (\is_array($config['label'] ?? null) ? $config['label'][0] ?? $name : $name),
                'input_type' => (string) ($config['inputType'] ?? ''),
                'mandatory' => match ($settings['mandatory'] ?? null) {
                    'yes' => true,
                    'no' => false,
                    default => (bool) ($config['eval']['mandatory'] ?? false),
                },
            ];

            $callback = $config['options_callback'] ?? null;

            // The options of an attribute; other callbacks may need a record
            if ($callback instanceof \Closure && 'type' !== $name) {
                try {
                    $options = $callback(null);
                } catch (\Throwable) {
                    $options = null;
                }

                if (\is_array($options) && [] !== $options) {
                    $field['options'] = [];

                    foreach (\array_slice($options, 0, self::MAX_OPTIONS, true) as $value => $label) {
                        $field['options'][] = ['value' => (string) $value, 'label' => \is_scalar($label) ? (string) $label : ''];
                    }

                    $field['option_count'] = \count($options);
                }
            }

            $fields[] = $field;
        }

        return $fields;
    }
}
