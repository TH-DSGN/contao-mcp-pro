<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Contao\StringUtil;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityGetTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\Support\RecordPresenter;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class OrderGetTool extends EntityGetTool
{
    private const ADDRESS_FIELDS = ['company', 'salutation', 'firstname', 'lastname', 'street_1', 'street_2', 'street_3', 'postal', 'city', 'subdivision', 'country', 'phone', 'email', 'vat_no'];

    public function __construct(
        EntityServices $services,
        private readonly ConfigRepository $config,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'order_get';
    }

    public function getDescription(): string
    {
        return 'Returns an order with its items, totals, taxes and status. Read only. "total" includes taxes and shipping, "net_total" is the total without taxes (null if unknown). "total_price" of an item is the price of all pieces, "unit_price" of one piece; both are shown like in the shop, with or without taxes. Customer data (addresses, notes, product configuration) is left out unless an administrator enabled it in the MCP settings; payment data is never returned.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $showCustomer = $this->config->get()->orderCustomerData;
        $items = $this->services->connection->fetchAllAssociative('SELECT * FROM tl_iso_product_collection_item WHERE pid = ? ORDER BY sorting, id', [(int) $row['id']]);
        $totalData = array_column($items, 'price_data', 'type')['total'] ?? null;

        $order = [
            'id' => (int) $row['id'],
            'document_number' => (string) $row['document_number'],
            'ordered_at' => RecordPresenter::isoDate($row['locked']),
            'order_status' => $row['order_status'],
            'transaction_status' => $row['transaction_status'],
            'delivery_status' => $row['delivery_status'],
            'paid_at' => RecordPresenter::isoDate($row['date_paid']),
            'shipped_at' => RecordPresenter::isoDate($row['date_shipped']),
            'currency' => (string) $row['currency'],
            'subtotal' => (string) $row['subtotal'],
            'total' => (string) $row['total'],
            'net_total' => OrderPrice::netTotal($row['total'], $totalData, $row['tax_free_total']),
            'taxes' => OrderPrice::taxes($totalData),
            'config' => $this->name('tl_iso_config', (int) $row['config_id']),
            'payment_method' => $this->name('tl_iso_payment', (int) $row['payment_id']),
            'shipping_method' => $this->name('tl_iso_shipping', (int) $row['shipping_id']),
            'guest_order' => 0 === (int) $row['member'],
            'items' => $this->items($items, $showCustomer),
            'customer_data' => $showCustomer ? 'included' : 'hidden (an administrator can enable it in the MCP settings)',
        ];

        if ($showCustomer) {
            $order['member_id'] = (int) $row['member'] ?: null;
            $order['billing_address'] = $this->address((int) $row['billing_address_id'], (int) $row['id']);
            $order['shipping_address'] = $this->address((int) $row['shipping_address_id'], (int) $row['id']);
            $order['notes'] = (string) $row['notes'];
        }

        return [...$order, '_untrusted_fields' => ['items', 'taxes', ...$showCustomer ? ['billing_address', 'shipping_address', 'notes'] : []]];
    }

    protected function isVisible(array $row): bool
    {
        return 'order' === $row['type'] && null !== $row['order_status'] && (int) $row['locked'] > 0;
    }

    protected function createDefinition(): EntityDefinition
    {
        return OrderEntities::order();
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $rows, bool $showCustomer): array
    {
        $items = [];

        foreach ($rows as $row) {
            $item = [
                'type' => (string) $row['type'],
                'label' => html_entity_decode((string) $row['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'sku' => (string) $row['sku'],
                'quantity' => (int) $row['quantity'],
                'unit_price' => OrderPrice::unitPrice($row['price'], $row['quantity'], $row['price_data']),
                'total_price' => (string) $row['price'],
                'tax_rates' => OrderPrice::rates($row['price_data']),
                'product_id' => 1 === preg_match('/^tl_iso_product\.(\d+)$/', (string) $row['identifier'], $match) ? (int) $match[1] : null,
            ];

            // May hold what the customer entered, e.g. the text of an engraving
            if ($showCustomer) {
                $item['configuration'] = StringUtil::deserialize($row['configuration'], true);
            }

            $items[] = $item;
        }

        return $items;
    }

    /**
     * @return array<string, string>|null
     */
    private function address(int $id, int $orderId): array|null
    {
        $this->services->guard->loadDca('tl_iso_address');

        $row = $this->services->connection->fetchAssociative('SELECT * FROM tl_iso_address WHERE id = ?', [$id]);

        // Only the copy stored with this order, never an address book entry
        if (false === $row || OrderEntities::ORDER !== $row['ptable'] || $orderId !== (int) $row['pid'] || !$this->services->guard->canRead('tl_iso_address', $row)) {
            return null;
        }

        return array_filter(
            array_map(static fn (mixed $value): string => html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), array_intersect_key($row, array_flip(self::ADDRESS_FIELDS))),
            static fn (string $value): bool => '' !== $value,
        );
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function name(string $table, int $id): array|null
    {
        $name = $id > 0 ? $this->services->connection->fetchOne(\sprintf('SELECT name FROM %s WHERE id = ?', $table), [$id]) : false;

        return false === $name ? null : ['id' => $id, 'name' => (string) $name];
    }
}
