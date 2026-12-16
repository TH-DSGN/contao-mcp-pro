<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Notification;

use Doctrine\DBAL\Connection;

/**
 * Messages and languages show the fields of their gateway type. The Notification
 * Center switches the default palette in an onload callback of the back end form,
 * which the writer does not run; this does the same for one record.
 */
final class GatewayPalette
{
    /**
     * @var array<string, string>
     */
    private static array $defaults = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function forGateway(string $table, int $gatewayId): void
    {
        $type = $this->connection->fetchOne('SELECT type FROM tl_nc_gateway WHERE id = ?', [$gatewayId]);

        $this->apply($table, \is_string($type) ? $type : null);
    }

    public function forMessage(string $table, int $messageId): void
    {
        $gateway = $this->connection->fetchOne('SELECT gateway FROM tl_nc_message WHERE id = ?', [$messageId]);

        $this->forGateway($table, false === $gateway ? 0 : (int) $gateway);
    }

    private function apply(string $table, string|null $type): void
    {
        $palettes = $GLOBALS['TL_DCA'][$table]['palettes'] ?? null;

        if (!\is_array($palettes)) {
            return;
        }

        self::$defaults[$table] ??= \is_string($palettes['default'] ?? null) ? $palettes['default'] : '';

        $GLOBALS['TL_DCA'][$table]['palettes']['default'] = null !== $type && '' !== $type && 'default' !== $type && \is_string($palettes[$type] ?? null)
            ? $palettes[$type]
            : self::$defaults[$table];
    }
}
