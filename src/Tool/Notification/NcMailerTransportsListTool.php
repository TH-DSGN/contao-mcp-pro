<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Contao\CoreBundle\Mailer\AvailableTransports;
use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

/**
 * Mailer transports from the Symfony/Contao configuration (framework.mailer and
 * contao.mailer.transports), by name and sender only; DSNs carry credentials and
 * are never returned.
 */
final class NcMailerTransportsListTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly AvailableTransports $availableTransports,
    ) {
    }

    public function getName(): string
    {
        return 'nc_mailer_transports_list';
    }

    public function getDescription(): string
    {
        return 'Lists the mailer transports configured for this installation (name and sender address, never credentials). Use a name as mailerTransport in nc_gateway_create or nc_gateway_update; transports themselves are configured in the server configuration, not through MCP.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'List mailer transports', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function getRequiredExtension(): array
    {
        return ['bundle' => NotificationEntities::BUNDLE, 'package' => NotificationEntities::PACKAGE];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->extensions->require(NotificationEntities::BUNDLE, NotificationEntities::PACKAGE);
        $this->guard->denyUnlessModule('nc_gateways');

        $items = [];

        foreach ($this->availableTransports->getTransports() as $transport) {
            $items[] = ['name' => $transport->getName(), 'from' => $transport->getFrom()];
        }

        return [
            'items' => $items,
            'default' => 'Leave mailerTransport empty to use the default transport of the installation.',
            '_untrusted_fields' => ['items'],
        ];
    }
}
