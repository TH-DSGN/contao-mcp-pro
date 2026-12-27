<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\System;

use Composer\InstalledVersions;
use Contao\Config;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Migration\CommandCompiler;
use Contao\CoreBundle\Migration\MigrationCollection;
use Doctrine\DBAL\Connection;
use Mcp\Schema\ToolAnnotations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use ThDsgn\ContaoMcpBundle\Config\AuthMode;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\License\LicenseGateInterface;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;
use ThDsgn\ContaoMcpBundle\Tool\ToolInterface;

/**
 * Checks the configuration of the installation: database, migrations, cron, PHP
 * settings and the MCP endpoint. Answers never contain secrets.
 */
final class HealthCheckTool implements ToolInterface
{
    private const MIN_MEMORY = 256 * 1024 * 1024;

    private const MIN_DISK = 1024 * 1024 * 1024;

    private const CRON_MAX_AGE = 86400;

    /**
     * @param bool|null $reported what opcache_get_status() says, null if the host does not allow to read it
     */
    public static function isOpcacheActive(bool|null $reported, bool $loaded, string $setting): bool
    {
        return $reported ?? ($loaded && filter_var($setting, FILTER_VALIDATE_BOOL));
    }

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
        private readonly PermissionGuard $guard,
        private readonly ConfigRepository $config,
        private readonly LicenseGateInterface $licenseGate,
        #[Autowire(service: 'contao.migration.collection')]
        private readonly MigrationCollection $migrations,
        #[Autowire(service: 'contao.migration.command_compiler')]
        private readonly CommandCompiler $commandCompiler,
        private readonly string $environment,
        private readonly string $projectDir,
        #[Autowire(param: 'kernel.debug')]
        private readonly bool $debug,
    ) {
    }

    public function getName(): string
    {
        return 'health_check';
    }

    public function getDescription(): string
    {
        return 'Checks this Contao installation and returns a list of checks with status ok, warning or error: database connection, pending migrations and database changes, cron, environment and debug mode, PHP memory and OPcache, disk space, administrator e-mail and the MCP endpoint settings. Only for administrators. Use it when something does not work or before a go-live; site_info gives the versions.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return new ToolAnnotations(title: 'Health check', readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false);
    }

    public function isBaseTool(): bool
    {
        return false;
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        if (!$this->guard->isGranted('ROLE_ADMIN')) {
            throw new ToolException(ErrorCode::PermissionDenied, 'Only administrators may run the health check.');
        }

        $checks = [];
        $database = $this->database();
        $checks[] = $database;

        if ('ok' === $database['status']) {
            $checks[] = $this->migrations();
            $checks[] = $this->schema();
            $checks[] = $this->cron();
        }

        $checks[] = $this->environment();
        $checks[] = $this->memory();
        $checks[] = $this->opcache();
        $checks[] = $this->disk();
        $checks[] = $this->adminEmail();
        $checks[] = $this->endpoint();
        $checks[] = $this->license();

        $statuses = array_column($checks, 'status');

        return [
            'status' => \in_array('error', $statuses, true) ? 'error' : (\in_array('warning', $statuses, true) ? 'warning' : 'ok'),
            'contao_version' => InstalledVersions::getPrettyVersion('contao/core-bundle'),
            'php_version' => PHP_VERSION,
            'checks' => $checks,
        ];
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private static function check(string $name, string $status, string $message): array
    {
        \assert(\in_array($status, ['ok', 'warning', 'error'], true));

        return ['name' => $name, 'status' => $status, 'message' => $message];
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function database(): array
    {
        try {
            $this->connection->executeQuery('SELECT 1');
        } catch (\Throwable) {
            return self::check('database', 'error', 'The database cannot be reached.');
        }

        return self::check('database', 'ok', 'The database connection works.');
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function migrations(): array
    {
        try {
            $pending = array_map('strval', [...$this->migrations->getPendingNames()]);
        } catch (\Throwable) {
            return self::check('migrations', 'warning', 'The pending migrations could not be determined.');
        }

        if ([] === $pending) {
            return self::check('migrations', 'ok', 'No migrations are pending.');
        }

        return self::check('migrations', 'error', \sprintf('%d migration(s) pending: %s. Run "contao:migrate" or the Contao Manager.', \count($pending), implode(', ', \array_slice($pending, 0, 5))));
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function schema(): array
    {
        try {
            $all = $this->commandCompiler->compileCommands();
            $withoutDrops = $this->commandCompiler->compileCommands(true);
        } catch (\Throwable) {
            return self::check('database_schema', 'warning', 'The database schema could not be compared.');
        }

        if ([] !== $withoutDrops) {
            return self::check('database_schema', 'error', \sprintf('%d database change(s) are missing (new tables or fields). Run "contao:migrate" or the Contao Manager.', \count($withoutDrops)));
        }

        if ([] !== $all) {
            return self::check('database_schema', 'warning', \sprintf('%d obsolete table(s) or field(s) could be dropped (e.g. from removed extensions). Optional; check before dropping.', \count($all)));
        }

        return self::check('database_schema', 'ok', 'The database schema is up to date.');
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function cron(): array
    {
        try {
            $last = $this->connection->fetchOne('SELECT MAX(lastRun) FROM tl_cron_job');
        } catch (\Throwable) {
            return self::check('cron', 'warning', 'The cron state could not be read.');
        }

        $time = \is_string($last) ? strtotime($last) : false;

        if (false === $time) {
            return self::check('cron', 'warning', 'The Contao cron has never run. Set up a system cron job ("contao:cron" every minute) or enable the cron in the back end.');
        }

        if (time() - $time > self::CRON_MAX_AGE) {
            return self::check('cron', 'warning', \sprintf('The Contao cron last ran on %s. Set up a system cron job ("contao:cron" every minute).', date(DATE_ATOM, $time)));
        }

        return self::check('cron', 'ok', \sprintf('The Contao cron last ran on %s.', date(DATE_ATOM, $time)));
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function environment(): array
    {
        if ('prod' !== $this->environment || $this->debug) {
            return self::check('environment', 'warning', \sprintf('The installation runs in the "%s" environment%s. Live sites should run in "prod" without debug mode.', $this->environment, $this->debug ? ' with debug mode' : ''));
        }

        return self::check('environment', 'ok', 'Production environment without debug mode.');
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function memory(): array
    {
        $limit = self::bytes((string) \ini_get('memory_limit'));

        if (-1 !== $limit && $limit < self::MIN_MEMORY) {
            return self::check('php_memory', 'warning', \sprintf('The PHP memory_limit is %s; Contao recommends at least 256M.', \ini_get('memory_limit')));
        }

        return self::check('php_memory', 'ok', \sprintf('The PHP memory_limit is %s.', -1 === $limit ? 'unlimited' : \ini_get('memory_limit')));
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function opcache(): array
    {
        // Plesk, among others, disables opcache_get_status() by default, so the status
        // cannot be read there
        $readable = \function_exists('opcache_get_status') && '' === (string) \ini_get('opcache.restrict_api');

        $enabled = self::isOpcacheActive(
            $readable ? false !== @opcache_get_status(false) : null,
            \extension_loaded('Zend OPcache'),
            (string) \ini_get('opcache.enable'),
        );

        if (!$enabled && 'prod' === $this->environment) {
            return self::check('opcache', 'warning', 'OPcache is not active; the site is slower than it could be.');
        }

        return self::check('opcache', 'ok', $enabled ? 'OPcache is active.' : 'OPcache is not active (not needed outside "prod").');
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function disk(): array
    {
        $free = @disk_free_space($this->projectDir);

        if (false === $free) {
            return self::check('disk_space', 'ok', 'The free disk space cannot be determined on this server.');
        }

        $message = \sprintf('%.1f GB free.', $free / 1024 / 1024 / 1024);

        return self::check('disk_space', $free < self::MIN_DISK ? 'warning' : 'ok', $message);
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function adminEmail(): array
    {
        $this->framework->initialize();
        $email = (string) $this->framework->getAdapter(Config::class)->get('adminEmail');

        if ('' === $email) {
            return self::check('admin_email', 'warning', 'No administrator e-mail address is set (system settings); forms and notifications may not be sent.');
        }

        return self::check('admin_email', 'ok', 'An administrator e-mail address is set.');
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function endpoint(): array
    {
        $config = $this->config->get();

        if (AuthMode::None === $config->authMode) {
            return self::check('mcp_endpoint', 'warning', 'The MCP endpoint runs without authentication. Only use this on local development instances.');
        }

        if (null === $config->backendUrl) {
            return self::check('mcp_endpoint', 'warning', 'No back end URL is configured for the MCP endpoint; behind a reverse proxy OAuth may use the wrong host.');
        }

        return self::check('mcp_endpoint', 'ok', \sprintf('Authentication "%s"%s.', $config->authMode->value, $config->lazyMode ? ', lazy mode' : ''));
    }

    /**
     * @return array{name: string, status: 'ok'|'warning'|'error', message: string}
     */
    private function license(): array
    {
        $status = $this->licenseGate->status();

        $level = $status->active ? (null === $status->message ? 'ok' : 'warning') : 'error';

        return self::check('license', $level, \sprintf('License state: %s.', $status->state).(null === $status->message ? '' : ' '.$status->message));
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);

        if ('' === $value || '-1' === $value) {
            return -1;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
