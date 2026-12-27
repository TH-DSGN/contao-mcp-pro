<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Rsce;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\System;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * The fields of an RSCE content element type, i.e. the shape of its rsce_data.
 */
final class RsceTypeGetTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly RsceConfig $config,
        private readonly RsceDataNormalizer $normalizer,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function getName(): string
    {
        return 'rsce_type_get';
    }

    public function getDescription(): string
    {
        return 'Returns the fields of a RockSolid Custom Elements content element type (from rsce_type_list): name, input type, label, mandatory, options, and for lists the item fields with min/max items. Pass the values as an object in fields.rsce_data of content_create or content_update (it replaces the whole data; read the current data with content_get first). Files as path or UUID, pages as IDs, checkboxes as booleans, lists as arrays of objects. Standard fields such as headline are separate element fields.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'pattern' => '^rsce_', 'description' => 'Element type, e.g. "rsce_teaser".'],
            ],
            'required' => ['type'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Get a custom element type', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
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

        $type = (string) ($arguments['type'] ?? '');
        $types = $this->config->contentTypes();
        $config = isset($types[$type]) ? $this->config->config($type) : null;

        if (null === $config || !$this->guard->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_ELEMENT_TYPE, $type)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('The custom element type "%s" does not exist or is not available to you.', $type), 'Call rsce_type_list for the available types.');
        }

        return [
            'type' => $type,
            'label' => $types[$type],
            'description' => \is_array($config['label'] ?? null) && \is_string($config['label'][1] ?? null) ? $config['label'][1] : '',
            'standard_fields' => RsceConfig::standardFields($config),
            'fields' => $this->normalizer->describe(\is_array($config['fields'] ?? null) ? $config['fields'] : []),
            '_untrusted_fields' => ['label', 'description', 'fields'],
        ];
    }
}
