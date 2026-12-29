<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Backend;

use Contao\BackendUser;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use ThDsgn\ContaoMcpBundle\Activity\ActivityLogger;
use ThDsgn\ContaoMcpBundle\Auth\ApiTokenManager;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthKeyStore;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\OAuthUrls;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\RegistrationWindow;
use ThDsgn\ContaoMcpBundle\Auth\OAuth\Repository\ClientRepository;
use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Config\McpConfig;
use ThDsgn\ContaoMcpBundle\License\LicenseBackend;
use ThDsgn\ContaoMcpBundle\License\LicenseGateInterface;
use ThDsgn\ContaoMcpBundle\Tool\ToolRegistry;
use Twig\Environment;

/**
 * Status, configuration, activity, tools and API tokens. Administrators only.
 * Every change is a POST with Contao's request token, followed by a redirect.
 */
class McpServerBackend
{
    public const TABS = ['status', 'config', 'activity', 'tools', 'tokens'];

    private const FLASH_CONFIRM = 'contao_mcp.confirm';

    private const FLASH_ERROR = 'contao_mcp.error';

    private const FLASH_TOKEN = 'contao_mcp.new_token';

    public function __construct(
        private readonly ConfigRepository $configRepository,
        private readonly ToolRegistry $toolRegistry,
        private readonly ApiTokenManager $tokenManager,
        private readonly ClientRepository $clientRepository,
        private readonly RegistrationWindow $registrationWindow,
        private readonly OAuthUrls $oauthUrls,
        private readonly OAuthKeyStore $keyStore,
        private readonly LicenseGateInterface $licenseGate,
        private readonly Connection $connection,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly Environment $twig,
        private readonly ContaoCsrfTokenManager $csrfTokenManager,
        private readonly LicenseBackend|null $licenseBackend = null,
    ) {
    }

    public function handle(Request $request): Response|string
    {
        $user = $this->tokenStorage->getToken()?->getUser();

        if (!$user instanceof BackendUser || !$user->isAdmin) {
            throw new AccessDeniedException('The MCP server module is only available to administrators.');
        }

        $tab = (string) $request->query->get('tab', 'status');
        $tabs = null === $this->licenseBackend ? self::TABS : [...self::TABS, 'license'];
        $tab = \in_array($tab, $tabs, true) ? $tab : 'status';

        if ('POST' === $request->getMethod()) {
            $query = $this->handlePost($request, $tab);

            return new RedirectResponse($this->url($tab, $query));
        }

        $session = $request->hasSession() ? $request->getSession() : null;
        $flashes = $session instanceof FlashBagAwareSessionInterface ? $session->getFlashBag() : null;

        $config = $this->configRepository->get();

        return $this->twig->render('@ContaoMcp/backend/mcp_server.html.twig', [
            'tab' => $tab,
            'tabs' => array_combine($tabs, array_map(fn (string $t): string => $this->url($t), $tabs)),
            'action' => $this->url($tab, $request->query->has('id') ? ['id' => $request->query->get('id')] : []),
            'confirmations' => $flashes?->get(self::FLASH_CONFIRM) ?? [],
            'errors' => $flashes?->get(self::FLASH_ERROR) ?? [],
            'new_token' => ($flashes?->get(self::FLASH_TOKEN) ?? [])[0] ?? null,
            'config' => $config,
            'request_token' => $this->csrfTokenManager->getDefaultTokenValue(),
            ...match ($tab) {
                'status' => $this->statusData($config),
                'config' => ['auth_modes' => array_map(static fn (AuthMode $m): string => $m->value, AuthMode::cases())],
                'activity' => $this->activityData((string) $request->query->get('kind', '')),
                'tools' => $this->toolsData($config),
                'tokens' => $this->tokensData((int) $request->query->get('id', 0)),
                'license' => ['license_tab' => $this->licenseBackend?->data()],
            },
        ]);
    }

    /**
     * @return array<string, mixed> Query parameters for the redirect
     */
    private function handlePost(Request $request, string $tab): array
    {
        $post = $request->request;

        switch ((string) $post->get('action')) {
            case 'save_config':
                $this->saveConfig($request);

                return [];

            case 'save_tools':
                $enabled = $post->all()['enabled'] ?? [];
                $enabled = \is_array($enabled) ? $enabled : [];

                $disabled = [];

                foreach ($this->toolRegistry->all() as $tool) {
                    if (!$tool->isBaseTool() && !\in_array($tool->getName(), $enabled, true)) {
                        $disabled[] = $tool->getName();
                    }
                }

                $this->configRepository->save($this->configRepository->get()
                    ->with(['disabled_tools' => $disabled]));

                $this->flash($request, self::FLASH_CONFIRM, $this->trans('saved'));

                return [];

            case 'open_registration':
                $until = $this->registrationWindow->open();
                $this->flash($request, self::FLASH_CONFIRM, $this->trans('registration_opened', date('H:i', $until)));

                return [];

            case 'close_registration':
                $this->registrationWindow->close();

                $this->flash($request, self::FLASH_CONFIRM, $this->trans('registration_closed'));

                return [];

            case 'revoke_client':
                $this->clientRepository->delete((int) $post->get('id'));

                $this->flash($request, self::FLASH_CONFIRM, $this->trans('client_revoked'));

                return [];

            case 'create_token':
                $userId = (int) $post->get('user');
                $name = trim((string) $post->get('name'));
                $days = (int) $post->get('days');

                if ($userId < 1 || '' === $name || $days < 1 || $days > ApiTokenManager::MAX_LIFETIME_DAYS || false === $this->connection->fetchOne('SELECT id FROM tl_user WHERE id = ?', [$userId])) {
                    $this->flash($request, self::FLASH_ERROR, $this->trans('token_invalid', ApiTokenManager::MAX_LIFETIME_DAYS));

                    return ['id' => $userId];
                }

                [, $plain] = $this->tokenManager->create($userId, mb_substr($name, 0, 128), $days);

                $this->flash($request, self::FLASH_TOKEN, $plain);

                return ['id' => $userId];

            case 'revoke_token':
                $token = $this->tokenManager->find((int) $post->get('id'));

                if (null !== $token) {
                    $this->tokenManager->revoke($token->id);

                    $this->flash($request, self::FLASH_CONFIRM, $this->trans('token_revoked'));
                }

                return ['id' => null === $token ? 0 : $token->userId];
        }

        if (null !== $this->licenseBackend && null !== ($result = $this->licenseBackend->handlePost($request))) {
            $this->flash($request, $result[0] ? self::FLASH_CONFIRM : self::FLASH_ERROR, $result[1]);
        }

        return [];
    }

    private function saveConfig(Request $request): void
    {
        $post = $request->request;
        $current = $this->configRepository->get();

        try {
            $config = $current
                ->with([
                    'configured' => true,
                    'path' => trim((string) $post->get('path')),
                    'backend_url' => trim((string) $post->get('backend_url')),
                    'auth_mode' => (string) $post->get('auth_mode'),
                    'none_mode_user' => trim((string) $post->get('none_mode_user')),
                    'lazy_mode' => '1' === $post->get('lazy_mode'),
                    'order_customer_data' => '1' === $post->get('order_customer_data'),
                    'test_email' => trim((string) $post->get('test_email')),
                ])
            ;
        } catch (\InvalidArgumentException) {
            $this->flash($request, self::FLASH_ERROR, $this->trans('config_invalid'));

            return;
        }

        if (null !== $config->testEmail && false === filter_var($config->testEmail, FILTER_VALIDATE_EMAIL)) {
            $this->flash($request, self::FLASH_ERROR, $this->trans('email_invalid'));

            return;
        }

        if (AuthMode::OAuth === $config->authMode && null === $config->backendUrl) {
            $this->flash($request, self::FLASH_ERROR, $this->trans('oauth_needs_url'));

            return;
        }

        if (AuthMode::None === $config->authMode && null === $config->noneModeUser) {
            $this->flash($request, self::FLASH_ERROR, $this->trans('none_needs_user'));

            return;
        }

        $this->configRepository->save($config);

        $this->flash($request, self::FLASH_CONFIRM, $this->trans('saved'));

        if ($config->path !== $current->path) {
            $this->flash($request, self::FLASH_CONFIRM, $this->trans('path_changed'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function statusData(McpConfig $config): array
    {
        $base = null === $config->backendUrl ? null : rtrim($config->backendUrl, '/');
        $now = time();

        $clients = $this->connection->fetchAllAssociative(
            "SELECT c.id, c.client_id, c.type, c.name, c.created_at, c.last_used_at,
                (SELECT COUNT(*) FROM tl_mcp_oauth_token t WHERE t.client = c.id AND t.type = 'refresh' AND t.revoked_at = 0 AND t.expires_at > ?) AS active_tokens
            FROM tl_mcp_oauth_client c ORDER BY c.last_used_at DESC, c.id DESC",
            [$now],
        );

        foreach ($clients as &$client) {
            $client['host'] = ClientRepository::TYPE_CIMD === $client['type'] ? parse_url((string) $client['client_id'], PHP_URL_HOST) : null;
        }

        return [
            'endpoint_url' => null === $base ? null : $base.$config->path,
            'oauth_enabled' => $this->oauthUrls->isEnabled(),
            'license' => $this->licenseGate->status(),
            'registration_open_until' => $this->registrationWindow->isOpen() ? $this->registrationWindow->getOpenUntil() : null,
            'clients' => $clients,
            'key_created_at' => $this->oauthUrls->isEnabled() ? $this->keyStore->getCreatedAt() : null,
            'tool_count' => \count($this->toolRegistry->enabled($config)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activityData(string $kind): array
    {
        $kinds = [ActivityLogger::KIND_TOOL, ActivityLogger::KIND_AUTH_FAILED, ActivityLogger::KIND_ACCESS_DENIED];
        $kind = \in_array($kind, $kinds, true) ? $kind : '';

        $rows = '' === $kind
            ? $this->connection->fetchAllAssociative('SELECT * FROM tl_mcp_activity ORDER BY id DESC LIMIT 200')
            : $this->connection->fetchAllAssociative('SELECT * FROM tl_mcp_activity WHERE kind = ? ORDER BY id DESC LIMIT 200', [$kind]);

        return [
            'entries' => $rows,
            'kind' => $kind,
            'kind_urls' => ['' => $this->url('activity'), ...array_combine($kinds, array_map(fn (string $k): string => $this->url('activity', ['kind' => $k]), $kinds))],
            'retention_days' => ActivityLogger::RETENTION_DAYS,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function toolsData(McpConfig $config): array
    {
        $tools = [];

        foreach ($this->toolRegistry->all() as $tool) {
            $tools[] = [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'base' => $tool->isBaseTool(),
                'missing_package' => $this->toolRegistry->missingPackage($tool),
                'enabled' => $tool->isBaseTool() || !\in_array($tool->getName(), $config->disabledTools, true),
            ];
        }

        return ['tools' => $tools];
    }

    /**
     * @return array<string, mixed>
     */
    private function tokensData(int $userId): array
    {
        $users = $this->connection->fetchAllAssociative('SELECT id, username, name FROM tl_user ORDER BY username');
        $userIds = array_map(static fn (array $u): int => (int) $u['id'], $users);

        if (!\in_array($userId, $userIds, true)) {
            $userId = 0;
        }

        return [
            'users' => $users,
            'user_id' => $userId,
            'user_urls' => array_combine($userIds, array_map(fn (int $id): string => $this->url('tokens', ['id' => $id]), $userIds)),
            'tokens' => $userId > 0 ? $this->tokenManager->findByUser($userId) : [],
            'max_days' => ApiTokenManager::MAX_LIFETIME_DAYS,
            'now' => time(),
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function url(string $tab, array $query = []): string
    {
        return $this->urlGenerator->generate('contao_backend', ['do' => 'mcp_server', 'tab' => $tab, ...$query]);
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;

        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }

    private function trans(string $key, int|string ...$args): string
    {
        $message = $this->translator->trans('MCP.'.$key, [], 'contao_mcp_server');

        return [] === $args ? $message : \sprintf($message, ...$args);
    }
}
