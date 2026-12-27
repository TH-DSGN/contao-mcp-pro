<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Contao\CoreBundle\Monolog\ContaoContext;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ExtensionToolInterface;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * The only tool that sends e-mail: one notification, only to the test address of
 * the MCP configuration, only with confirm: true. TestMailGuard rewrites every
 * recipient of the e-mails sent meanwhile, so the configured recipients never
 * receive anything.
 */
final class NcSendTestTool implements ExtensionToolInterface
{
    public function __construct(
        private readonly Extensions $extensions,
        private readonly PermissionGuard $guard,
        private readonly Connection $connection,
        private readonly ConfigRepository $config,
        private readonly NotificationCenterBridge $bridge,
        private readonly TestMailGuard $mailGuard,
        #[Autowire(service: 'monolog.logger.contao.general')]
        private readonly LoggerInterface $generalLogger,
    ) {
    }

    public function getName(): string
    {
        return 'nc_send_test';
    }

    public function getDescription(): string
    {
        return 'Sends one notification as a test e-mail, only to the test address set in the MCP server configuration (all recipients, CC and BCC are replaced; the subject gets "[TEST]"). Needs confirm: true and only works with e-mail gateways. Pass example tokens (e.g. form_name, form_email) to fill the placeholders: form_test returns the tokens of a form submission, nc_tokens_list lists all. Without a test address nothing is sent.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'notification_id' => ['type' => 'integer', 'description' => 'ID of the notification (nc_notification_list).'],
                'confirm' => ['type' => 'boolean', 'description' => 'Must be true: confirms that a real e-mail is sent to the test address.'],
                'language' => ['type' => 'string', 'description' => 'Language of the texts, e.g. "de". Default: the fallback language of each message.'],
                'tokens' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Example token values without ##, e.g. {"form_name": "Jane Doe", "form_email": "jane@example.com"}.'],
            ],
            'required' => ['notification_id', 'confirm'],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Send test notification', readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: true);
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

        $this->guard->denyUnlessModule('nc_notifications');
        $this->guard->loadDca('tl_nc_notification');

        $id = (int) ($arguments['notification_id'] ?? 0);
        $notification = $this->connection->fetchAssociative('SELECT * FROM tl_nc_notification WHERE id = ?', [$id]);

        if (false === $notification || !$this->guard->canRead('tl_nc_notification', $notification)) {
            throw new ToolException(ErrorCode::NotFound, \sprintf('Notification %d does not exist or is not visible to you.', $id), 'Call nc_notification_list to find it.');
        }

        $address = $this->config->get()->testEmail;

        if (null === $address || false === filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'No valid test address is configured, so nothing can be sent.', 'An administrator sets the test address in the back end module "MCP server" (configuration).');
        }

        if (true !== ($arguments['confirm'] ?? null)) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Sending a test e-mail needs confirm: true.', 'Ask the user to confirm, then call again with confirm: true. The e-mail goes only to the configured test address.');
        }

        $messages = $this->connection->fetchAllAssociative(
            "SELECT m.id, m.title, g.type AS gateway_type FROM tl_nc_message m LEFT JOIN tl_nc_gateway g ON g.id = m.gateway WHERE m.pid = ? AND m.published = 1 AND (m.start IS NULL OR m.start = '' OR CAST(m.start AS UNSIGNED) <= ?) AND (m.stop IS NULL OR m.stop = '' OR CAST(m.stop AS UNSIGNED) > ?) ORDER BY m.sorting",
            [$id, time(), time()],
        );

        if ([] === $messages) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Notification %d has no published message.', $id), 'Publish a message with nc_message_update first.');
        }

        $other = array_filter($messages, static fn (array $message): bool => 'mailer' !== $message['gateway_type']);

        if ([] !== $other) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Messages %s do not use an e-mail gateway; only e-mail can be redirected to the test address.', implode(', ', array_map(static fn (array $message): string => (string) $message['id'], $other))), 'Unpublish these messages for the test or test them in the back end.');
        }

        $tokens = [];

        foreach ((array) ($arguments['tokens'] ?? []) as $name => $value) {
            if (\is_string($name) && \is_scalar($value)) {
                $tokens[trim($name, '#')] = (string) $value;
            }
        }

        // Contao fills admin_email from the page or the system settings; outside a page
        // request it may be missing, which would make every address field invalid
        $tokens['admin_email'] ??= $address;

        $language = isset($arguments['language']) && '' !== trim((string) $arguments['language']) ? trim((string) $arguments['language']) : null;

        try {
            [$receipts, $redirected] = $this->mailGuard->run($address, fn (): array => $this->bridge->send($id, $tokens, $language));
        } catch (\Throwable $e) {
            throw new ToolException(ErrorCode::InternalError, 'The test e-mail could not be sent: '.NotificationCenterBridge::safeMessage($e->getMessage()));
        }

        $this->generalLogger->info(\sprintf('Notification ID %d sent as a test to the configured test address (via MCP)', $id), ['contao' => new ContaoContext(__METHOD__, ContaoContext::GENERAL, (string) $context->user->username, null, null, 'BE')]);

        return [
            'notification_id' => $id,
            'sent_to' => $address,
            'emails' => $redirected,
            'messages' => $receipts,
            'note' => 0 === $redirected ? 'No e-mail was handed to the mailer. Check the errors: missing tokens stay as ##name## and are not valid addresses, so pass example values in tokens.' : 'Only the test address received the e-mails, with "[TEST]" in the subject.',
        ];
    }
}
