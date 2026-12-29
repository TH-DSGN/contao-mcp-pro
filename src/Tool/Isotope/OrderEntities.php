<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityFilter;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Orders of Isotope, read only. Carts are stored in the same table.
 */
final class OrderEntities
{
    public const ORDER = 'tl_iso_product_collection';

    public const MODULE = 'iso_orders';

    public const DATE_PROPERTIES = [
        'from' => ['type' => 'string', 'description' => 'Ordered on or after this day (YYYY-MM-DD).'],
        'to' => ['type' => 'string', 'description' => 'Ordered on or before this day (YYYY-MM-DD).'],
    ];

    public static function order(): EntityDefinition
    {
        return new EntityDefinition(
            table: self::ORDER,
            label: 'order',
            module: self::MODULE,
            listTool: 'order_list',
            getTool: 'order_get',
            listColumns: [],
            searchColumns: ['document_number'],
            bundle: IsotopeEntities::BUNDLE,
            package: IsotopeEntities::PACKAGE,
            filters: self::filters(),
            orderBy: [['locked', 'DESC'], ['id', 'DESC']],
        );
    }

    /**
     * Only submitted orders, like the back end list; and the date range.
     *
     * @param array<string, mixed> $arguments
     *
     * @throws ToolException
     */
    public static function restrict(QueryBuilder $qb, array $arguments): void
    {
        $qb->andWhere("type = 'order' AND order_status IS NOT NULL AND locked > 0");

        foreach (['from' => ['>=', '00:00:00'], 'to' => ['<=', '23:59:59']] as $name => [$operator, $time]) {
            if (null === ($arguments[$name] ?? null)) {
                continue;
            }

            $value = \is_string($arguments[$name]) ? $arguments[$name] : '';
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value.' '.$time);

            if (false === $date || $date->format('Y-m-d') !== $value) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" must be a date like 2026-01-31.', $name));
            }

            $qb->andWhere(\sprintf('locked %s :order_%s', $operator, $name))->setParameter('order_'.$name, $date->getTimestamp());
        }
    }

    /**
     * @return array<string, EntityFilter>
     */
    public static function filters(): array
    {
        return [
            'order_status' => EntityFilter::equals('order_status', ['type' => 'string', 'description' => 'Status key as returned in "order_status".']),
            'config_id' => EntityFilter::equals('config_id', ['type' => 'integer', 'minimum' => 1, 'description' => 'Shop configuration ID.']),
        ];
    }
}
