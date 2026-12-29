<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Mcp\Schema\ToolAnnotations;
use ThDsgn\ContaoMcpBundle\Tool\Entity\AbstractEntityTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

final class OrderStatisticsTool extends AbstractEntityTool
{
    private const GROUPS = ['day' => 'Y-m-d', 'month' => 'Y-m', 'year' => 'Y'];

    public function getName(): string
    {
        return 'order_statistics';
    }

    public function getDescription(): string
    {
        return 'Number of orders and revenue of the Isotope shop in a period, per currency and order status, optionally per day, month or year. Counts every submitted order you may see, also cancelled or unpaid ones: use "by_status" or the order_status filter to leave them out. Sums use the order total including tax and shipping.';
    }

    public function getInputSchema(): array
    {
        $filters = [];

        foreach (OrderEntities::filters() as $name => $filter) {
            $filters[$name] = $filter->schema;
        }

        return [
            'type' => 'object',
            'properties' => [
                ...OrderEntities::DATE_PROPERTIES,
                'group_by' => ['type' => 'string', 'enum' => array_keys(self::GROUPS), 'description' => 'Also return the figures per day, month or year.'],
                'filters' => ['type' => 'object', 'properties' => $filters, 'additionalProperties' => false],
            ],
            'additionalProperties' => false,
        ];
    }

    public function getAnnotations(): ToolAnnotations
    {
        return $this->annotations('Order statistics', true);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $group = $arguments['group_by'] ?? null;

        if (null !== $group && !isset(self::GROUPS[$group])) {
            throw new ToolException(ErrorCode::ValidationFailed, 'Unknown value for "group_by".', 'Use day, month or year.');
        }

        $qb = $this->services->connection->createQueryBuilder()
            // The columns the voters read, without the large order data
            ->select('id', 'type', 'member', 'config_id', 'locked', 'currency', 'order_status', 'total', 'tax_free_total')
            ->from(OrderEntities::ORDER)
            ->orderBy('locked')
        ;

        OrderEntities::restrict($qb, $arguments);

        $filters = OrderEntities::filters();

        foreach (\is_array($arguments['filters'] ?? null) ? $arguments['filters'] : [] as $name => $value) {
            if (!isset($filters[$name])) {
                throw new ToolException(ErrorCode::ValidationFailed, \sprintf('Unknown filter "%s".', $name), 'Allowed filters: '.implode(', ', array_keys($filters)).'.');
            }

            $filters[$name]->apply($qb, $value);
        }

        $totals = [];
        $status = [];
        $periods = [];

        foreach ($qb->executeQuery()->iterateAssociative() as $row) {
            if (!$this->services->guard->canRead(OrderEntities::ORDER, $row)) {
                continue;
            }

            $currency = (string) $row['currency'];

            self::add($totals, $currency, ['currency' => $currency], $row);
            self::add($status, $row['order_status'].'|'.$currency, ['order_status' => (string) $row['order_status'], 'currency' => $currency], $row);

            if (null !== $group) {
                $period = date(self::GROUPS[$group], (int) $row['locked']);
                self::add($periods, $period.'|'.$currency, ['period' => $period, 'currency' => $currency], $row);
            }
        }

        return [
            'from' => $arguments['from'] ?? null,
            'to' => $arguments['to'] ?? null,
            'totals' => self::format($totals),
            'by_status' => self::format($status),
            ...null === $group ? [] : ['by_'.$group => self::format($periods)],
            '_untrusted_fields' => [],
        ];
    }

    protected function createDefinition(): EntityDefinition
    {
        return OrderEntities::order();
    }

    /**
     * Sums in cents, so that many orders do not add up rounding errors.
     *
     * @param array<string, array<string, mixed>> $sums
     * @param array<string, string>               $labels
     * @param array<string, mixed>                $row
     */
    private static function add(array &$sums, string $key, array $labels, array $row): void
    {
        $sums[$key] ??= [...$labels, 'orders' => 0, 'total' => 0, 'tax_free_total' => 0];
        ++$sums[$key]['orders'];
        $sums[$key]['total'] += (int) round((float) $row['total'] * 100);
        $sums[$key]['tax_free_total'] += (int) round((float) $row['tax_free_total'] * 100);
    }

    /**
     * @param array<string, array<string, mixed>> $sums
     *
     * @return list<array<string, mixed>>
     */
    private static function format(array $sums): array
    {
        return array_values(array_map(
            static fn (array $sum): array => [
                ...$sum,
                'total' => number_format($sum['total'] / 100, 2, '.', ''),
                'tax_free_total' => number_format($sum['tax_free_total'] / 100, 2, '.', ''),
            ],
            $sums,
        ));
    }
}
