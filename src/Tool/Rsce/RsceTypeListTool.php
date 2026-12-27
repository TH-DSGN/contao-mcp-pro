<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Rsce;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\System;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Content element types of RockSolid Custom Elements that the user may use.
 */
final class RsceTypeListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly RsceConfig $config,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function getName(): string
    {
        return 'rsce_type_list';
    }

    public function getDescription(): string
    {
        return 'Lists the custom content element types of RockSolid Custom Elements (type names start with "rsce_") that you may use. Call rsce_type_get for the fields of a type, then content_create or content_update with fields.type and fields.rsce_data.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List custom element types', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => RsceConfig::BUNDLE, 'package' => RsceConfig::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->extensions->require(RsceConfig::BUNDLE, RsceConfig::PACKAGE);
        $this->framework->getAdapter(System::class)->loadLanguageFile('default');

        $items = [];

        foreach ($this->config->contentTypes() as $type => $label) {
            if (!$this->guard->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_ELEMENT_TYPE, $type)) {
                continue;
            }

            $config = $this->config->config($type) ?? [];
            $description = \is_array($config['label'] ?? null) && \is_string($config['label'][1] ?? null) ? $config['label'][1] : '';

            $items[] = ['type' => $type, 'label' => $label, 'description' => $description];
        }

        return ['items' => $items, '_untrusted_fields' => ['items']];
    }
}
