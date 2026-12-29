<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Doctrine\DBAL\Query\QueryBuilder;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityListTool;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;

final class OrderListTool extends EntityListTool
{
    public function getName(): string
    {
        return 'order_list';
    }

    public function getDescription(): string
    {
        return 'Lists the orders of the Isotope shop, newest first, with number, date, total and status. Read only and without customer data. "q" searches the order number. order_get returns the items, order_statistics the revenue of a period.';
    }

    protected function extraProperties(): array
    {
        return OrderEntities::DATE_PROPERTIES;
    }

    protected function applyExtra(QueryBuilder $qb, array $arguments): void
    {
        OrderEntities::restrict($qb, $arguments);
    }

    protected function item(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'document_number' => (string) $row['document_number'],
            'ordered_at' => RecordPresenter::isoDate($row['locked']),
            'total' => (string) $row['total'],
            'currency' => (string) $row['currency'],
            'order_status' => $row['order_status'],
            'transaction_status' => $row['transaction_status'],
            'delivery_status' => $row['delivery_status'],
            'paid_at' => RecordPresenter::isoDate($row['date_paid']),
            'shipped_at' => RecordPresenter::isoDate($row['date_shipped']),
            'config_id' => (int) $row['config_id'],
        ];
    }

    protected function untrustedListFields(): array
    {
        return [];
    }

    protected function createDefinition(): EntityDefinition
    {
        return OrderEntities::order();
    }
}
