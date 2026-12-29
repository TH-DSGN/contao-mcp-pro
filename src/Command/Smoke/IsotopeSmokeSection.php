<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Command\Smoke;

use Doctrine\DBAL\Connection;
use ThDsgn\ContaoMcpBundle\Config\ConfigRepository;
use ThDsgn\ContaoMcpBundle\Security\McpSecurityContext;
use ThDsgn\ContaoMcpBundle\Security\PermissionGuard;
use ThDsgn\ContaoMcpBundle\Tool\Isotope\IsotopeEntities;
use ThDsgn\ContaoMcpBundle\Tool\Support\Extensions;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;
use ThDsgn\ContaoMcpBundle\Tool\ToolOutcome;

final class IsotopeSmokeSection implements SmokeSectionInterface
{
    public function __construct(
        private readonly SmokeFixtures $fixtures,
        private readonly McpSecurityContext $securityContext,
        private readonly Connection $connection,
        private readonly Extensions $extensions,
        private readonly ConfigRepository $config,
        private readonly PermissionGuard $guard,
        private readonly string $projectDir,
    ) {
    }

    public function getName(): string
    {
        return 'shop (Isotope)';
    }

    public function run(SmokeRunner $runner): void
    {
        if (!$this->extensions->has(IsotopeEntities::BUNDLE)) {
            foreach (['product_list', 'product_type_list'] as $tool) {
                $runner->assert('extension_not_available' === $this->error($runner->call($tool)), $tool.' without the extension returns extension_not_available');
            }

            return;
        }

        $f = $this->fixtures;
        $undo = (int) $this->connection->fetchOne('SELECT MAX(id) FROM tl_undo');
        $file = null;

        try {
            $tax = $f->insert('tl_iso_tax_class', ['tstamp' => time(), 'name' => 'MCP smoke '.$f->suffix]);
            $type = $this->type('simple', ['name', 'sku', 'alias', 'teaser', 'pages', 'price', 'images', 'published'], []);

            // Isotope allows SKU and price either on the product or on its variants, never
            // on both
            $variants = $this->type('variants', ['name', 'alias', 'teaser', 'published'], ['name', 'sku', 'price', 'published']);
            $tiers = $this->type('tiers', ['name', 'sku', 'price', 'published'], [], true);

            $page = $f->page(0, 'root', 'Shop root', ['dns' => 'mcp-shop-'.$f->suffix.'.invalid', 'published' => 0]);
            $first = $f->page($page, 'regular', 'Category one');
            $second = $f->page($page, 'regular', 'Category two');

            $types = $runner->call('product_type_get', ['id' => $variants]);
            $runner->assert(\in_array($type, $runner->idsOf($runner->call('product_type_list')->data), true) && ['name', 'sku', 'price', 'published'] === array_column($types->data['variant_fields'] ?? [], 'name') && ['name'] === ($types->data['inheritable_fields'] ?? null), 'product_type_list and product_type_get describe the product type');

            $fields = ['name' => 'Shirt & '.$f->suffix, 'sku' => 'MCP-'.$f->suffix, 'teaser' => 'Soft', 'price' => ['price' => '19.9', 'tax_class' => $tax], 'pages' => [$second, $first]];
            $dry = $runner->call('product_create', ['type_id' => $type, 'fields' => $fields, 'dry_run' => true]);
            $runner->assert(!$dry->isError && 0 === $this->count($type), 'product_create dry run stores nothing'.$this->message($dry));

            $created = $runner->call('product_create', ['type_id' => $type, 'fields' => $fields]);
            $id = $this->id($created);
            $f->track('tl_iso_product', $id);
            $product = $runner->call('product_get', ['id' => $id])->data;

            $runner->assert($id > 0 && $fields['name'] === ($product['name'] ?? null) && ['price' => '19.90', 'tax_class' => $tax] === ($product['price'] ?? null) && false === ($product['published'] ?? null) && '' !== ($product['alias'] ?? ''), 'product_create stores the fields, unpublished and with an alias'.$this->message($created));
            $runner->assert([$second, $first] === array_column($product['pages'] ?? [], 'id'), 'product_create assigns the categories in order');
            $runner->assert('validation_failed' === $this->error($runner->call('product_create', ['type_id' => $type, 'fields' => ['name' => 'x', 'price' => '1']])), 'product_create needs the mandatory SKU');
            $runner->assert('validation_failed' === $this->error($runner->call('product_create', ['type_id' => $type, 'fields' => $fields])), 'product_create refuses a duplicate SKU');
            $runner->assert('validation_failed' === $this->error($runner->call('product_update', ['id' => $id, 'fields' => ['price' => '1.299,00']])), 'product_update refuses an ambiguous price');

            $change = $runner->call('product_update', ['id' => $id, 'fields' => ['price' => 24.5], 'dry_run' => true]);
            $runner->assert(['old' => ['price' => '19.90', 'tax_class' => $tax], 'new' => ['price' => '24.50', 'tax_class' => $tax]] === ($change->data['changes']['price'] ?? null) && '19.90' === ($runner->call('product_get', ['id' => $id])->data['price']['price'] ?? null), 'product_update dry run shows the old and new price and keeps the tax class'.$this->message($change));

            $same = $runner->call('product_update', ['id' => $id, 'fields' => array_intersect_key($product, array_flip(['name', 'teaser', 'price'])) + ['pages' => array_column($product['pages'], 'id')]]);
            $runner->assert(!$same->isError && false === ($same->data['changed'] ?? null), 'product_update with the values of product_get changes nothing'.$this->message($same));

            $versions = $this->versions($id);
            $moved = $runner->call('product_update', ['id' => $id, 'fields' => ['pages' => [$first]]]);

            $runner->assert(!$moved->isError && [$first] === array_column($runner->call('product_get', ['id' => $id])->data['pages'] ?? [], 'id') && $versions < $this->versions($id), 'product_update replaces the categories and adds a version'.$this->message($moved));
            $runner->assert([$id] === $runner->idsOf($runner->call('product_list', ['filters' => ['page_id' => $first, 'type' => $type]])->data), 'product_list filters by category and type');

            $article = $f->insert('tl_article', ['pid' => $first, 'sorting' => 128, 'tstamp' => time(), 'title' => 'Checkout', 'alias' => 'mcp-checkout-'.$f->suffix, 'inColumn' => 'main']);
            $checkout = $runner->call('content_create', ['parent_id' => $article, 'fields' => ['type' => 'iso_checkout', 'iso_checkout_method' => 'guest', 'orderCompleteJumpTo' => $second]]);
            $f->track('tl_content', $this->id($checkout));
            $runner->assert('guest' === ($checkout->data['changes']['iso_checkout_method']['new'] ?? null) && $second === ($checkout->data['changes']['orderCompleteJumpTo']['new'] ?? null), 'content_create reports the settings of a checkout element'.$this->message($checkout));

            $file = $this->images($runner, $id, $first);

            $parent = $this->variants($runner, $variants, $tax);

            $this->tiers($runner, $tiers, $tax);

            $used = $runner->call('page_delete', ['id' => $first, 'dry_run' => true]);
            $runner->assert('blocked_by_usage' === $this->error($used), 'page_delete is blocked while products are in this category'.$this->message($used));

            $this->editors($runner, $page, $id, $parent, [$type, $variants], $tiers);
            $this->orders($runner, $page, $id);

            $deleted = $runner->call('product_delete', ['id' => $id]);
            $runner->assert(!$deleted->isError && 0 === $this->count($type) && 0 === (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_iso_product_category WHERE product_id = ?', [$id]), 'product_delete deletes the product with its categories'.$this->message($deleted));

            $children = fn (): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_iso_product WHERE pid = ?', [$parent]);
            $before = $children();
            $deleted = $runner->call('product_delete', ['id' => $parent]);
            $runner->assert(2 === $before && !$deleted->isError && 0 === $this->count($variants) && 0 === $children(), 'product_delete deletes the variants of a product'.$this->message($deleted));
        } finally {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM tl_iso_product WHERE sku LIKE ?', ['MCP-'.$f->suffix.'%']) as $left) {
                $f->track('tl_iso_product', (int) $left);
                $this->connection->delete('tl_iso_product_category', ['product_id' => $left]);
            }

            if (null !== $file && is_file($file)) {
                unlink($file);
            }

            $this->connection->executeStatement("DELETE FROM tl_undo WHERE id > ? AND fromTable = 'tl_iso_product'", [$undo]);
            $f->cleanup();
        }
    }

    private function images(SmokeRunner $runner, int $id, int $page): string
    {
        $name = 'mcp-smoke-'.$this->fixtures->suffix.'.png';
        $stored = $this->projectDir.'/isotope/m/'.$name;
        $upload = $runner->call('file_upload', ['folder' => 'files', 'name' => $name, 'content_base64' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==']);
        $path = 'files/'.$name;

        try {
            $dry = $runner->call('product_update', ['id' => $id, 'fields' => ['images' => [$path]], 'dry_run' => true]);
            $runner->assert(!$upload->isError && !$dry->isError && !is_file($stored), 'product_update dry run copies no image'.$this->message($upload).$this->message($dry));

            $saved = $runner->call('product_update', ['id' => $id, 'fields' => ['images' => [['src' => $path, 'alt' => 'Front']]]]);
            $images = $runner->call('product_get', ['id' => $id])->data['images'] ?? [];
            $runner->assert(!$saved->isError && is_file($stored) && $name === ($images[0]['src'] ?? null) && 'Front' === ($images[0]['alt'] ?? null), 'product_update copies an image into the shop'.$this->message($saved));

            $again = $runner->call('product_update', ['id' => $id, 'fields' => ['images' => $images]]);

            $runner->assert(!$again->isError && false === ($again->data['changed'] ?? null), 'product_update keeps existing images'.$this->message($again));
            $runner->assert('not_found' === $this->error($runner->call('product_update', ['id' => $id, 'fields' => ['images' => ['files/../composer.json']]])), 'product_update refuses files outside of files/');
        } finally {
            $runner->call('file_delete', ['file' => $path, 'ignore_references' => true]);
        }

        return $stored;
    }

    private function variants(SmokeRunner $runner, int $type, int $tax): int
    {
        $sku = 'MCP-'.$this->fixtures->suffix;
        $parent = $runner->call('product_create', ['type_id' => $type, 'fields' => ['name' => 'Variants '.$this->fixtures->suffix]]);
        $id = $this->id($parent);
        $this->fixtures->track('tl_iso_product', $id);

        $runner->assert($id > 0 && null === ($runner->call('product_get', ['id' => $id])->data['price'] ?? null), 'product_create needs no SKU and price if the variants have them'.$this->message($parent));
        $runner->assert($runner->call('product_update', ['id' => $id, 'fields' => ['price' => '5']])->isError, 'product_update refuses a price on a product whose variants have it');

        $created = $runner->call('product_variant_create', ['product_id' => $id, 'fields' => ['sku' => $sku.'-L', 'price' => ['price' => '21.00', 'tax_class' => $tax], 'published' => true]]);
        $variant = $this->id($created);
        $data = $runner->call('product_get', ['id' => $variant])->data;

        $runner->assert($variant > 0 && ['name'] === ($data['inherit'] ?? null) && $sku.'-L' === ($data['sku'] ?? null) && true === ($data['published'] ?? null), 'product_variant_create inherits the fields that were not passed'.$this->message($created));

        $renamed = $runner->call('product_update', ['id' => $variant, 'fields' => ['name' => 'Large']]);
        $data = $runner->call('product_get', ['id' => $variant])->data;

        $runner->assert(!$renamed->isError && 'Large' === ($data['name'] ?? null) && [] === ($data['inherit'] ?: []), 'product_update of a variant ends the inheritance of a changed field'.$this->message($renamed));
        $runner->assert([$variant] === $runner->idsOf($runner->call('product_variant_list', ['product_id' => $id])->data) && !\in_array($variant, $runner->idsOf($runner->call('product_list', ['q' => $sku])->data), true) && 1 === ($runner->call('product_get', ['id' => $id])->data['variant_count'] ?? null), 'product_variant_list shows the variant, product_list does not');
        $runner->assert('validation_failed' === $this->error($runner->call('product_variant_create', ['product_id' => $variant, 'fields' => ['sku' => 'x']])), 'product_variant_create refuses a variant as parent');

        return $id;
    }

    private function tiers(SmokeRunner $runner, int $type, int $tax): void
    {
        $prices = [['price_tiers' => [['min' => 1, 'price' => '10.00'], ['min' => 10, 'price' => '8.50']], 'tax_class' => $tax]];
        $created = $runner->call('product_create', ['type_id' => $type, 'fields' => ['name' => 'Tiers', 'sku' => 'MCP-'.$this->fixtures->suffix.'-T', 'prices' => $prices]]);
        $id = $this->id($created);
        $data = $runner->call('product_get', ['id' => $id])->data;

        $runner->assert($id > 0 && $prices[0]['price_tiers'] === ($data['prices'][0]['price_tiers'] ?? null) && $tax === ($data['prices'][0]['tax_class'] ?? null), 'product_create stores tiered prices'.$this->message($created));

        $again = $runner->call('product_update', ['id' => $id, 'fields' => ['prices' => $data['prices']]]);

        $runner->assert(!$again->isError && false === ($again->data['changed'] ?? null), 'product_update keeps tiered prices that were read before'.$this->message($again));
        $runner->assert('validation_failed' === $this->error($runner->call('product_update', ['id' => $id, 'fields' => ['prices' => [['price_tiers' => [['min' => 1, 'price' => '1'], ['min' => 1, 'price' => '2']]]]]])), 'product_update refuses two tiers with the same quantity');
    }

    /**
     * @param list<int> $types
     */
    private function editors(SmokeRunner $runner, int $page, int $id, int $parent, array $types, int $other): void
    {
        $f = $this->fixtures;
        $cud = ['tl_iso_product::create', 'tl_iso_product::update', 'tl_iso_product::delete'];
        $fields = ['tl_iso_product::name', 'tl_iso_product::sku', 'tl_iso_product::price', 'tl_iso_product::teaser'];

        $run = fn (mixed $user, \Closure $checks): mixed => $this->securityContext->runAs($user, static fn (): mixed => $checks(new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'))));

        $run(
            $f->editor('shop', $page, ['iso_products'], allowedFields: $fields, cud: $cud, groupFields: ['iso_producttypes' => serialize($types)]),
            function (SmokeRunner $as) use ($runner, $id, $parent, $types, $other, $f): void {
                $listed = $runner->idsOf($as->call('product_type_list')->data);
                sort($listed);

                $runner->assert($types === $listed && 'not_found' === $this->error($as->call('product_create', ['type_id' => $other, 'fields' => ['name' => 'x']])), 'product_type_list and product_create (editor) are limited to the allowed product types');
                $runner->assert([] === array_diff($runner->idsOf($as->call('product_list', ['q' => $f->suffix])->data), [$id, $parent]), 'product_list (editor) hides products of other types');

                $changed = $as->call('product_update', ['id' => $id, 'fields' => ['teaser' => 'Editor']]);
                $runner->assert(!$changed->isError, 'product_update (editor) works for an allowed product type'.$this->message($changed));

                $variant = $as->call('product_variant_create', ['product_id' => $parent, 'fields' => ['name' => 'Editor', 'sku' => 'MCP-'.$f->suffix.'-E', 'price' => '5']]);
                $runner->assert(!$variant->isError, 'product_variant_create (editor) works for an allowed product type'.$this->message($variant));
            },
        );

        $run(
            $f->editor('othershop', $page, ['iso_products'], allowedFields: $fields, cud: $cud, groupFields: ['iso_producttypes' => serialize([$other])]),
            function (SmokeRunner $as) use ($runner, $id): void {
                $runner->assert('not_found' === $this->error($as->call('product_get', ['id' => $id])) && $as->call('product_update', ['id' => $id, 'fields' => ['name' => 'x']])->isError && $as->call('product_delete', ['id' => $id, 'dry_run' => true])->isError, 'products of other types are not visible (editor)');
            },
        );

        $run(
            $f->editor('noshop', $page, ['page', 'article']),
            function (SmokeRunner $as) use ($runner): void {
                $runner->assert('permission_denied' === $this->error($as->call('product_list')) && 'permission_denied' === $this->error($as->call('product_type_list')), 'products without the module are denied');
            },
        );
    }

    private function orders(SmokeRunner $runner, int $page, int $product): void
    {
        $f = $this->fixtures;
        $config = $f->insert('tl_iso_config', ['tstamp' => time(), 'name' => 'MCP smoke '.$f->suffix]);
        $foreign = $f->insert('tl_iso_config', ['tstamp' => time(), 'name' => 'MCP smoke other '.$f->suffix]);

        $day = (int) strtotime('2001-02-03 12:00:00');

        $order = static fn (int $configId, string $total, array $extra = []): int => $f->insert('tl_iso_product_collection', [
            'tstamp' => time(),
            'type' => 'order',
            'locked' => $day,
            'order_status' => 'mcp_smoke',
            'document_number' => 'MCP-'.$f->suffix.'-'.$total,
            'config_id' => $configId,
            'currency' => 'EUR',
            'total' => $total,
            'notes' => 'Secret note',
            'payment_data' => 'secret-payment',
            ...$extra,
        ]);

        $first = $order($config, '10.10');
        $second = $order($foreign, '20.20');
        $cart = $order($config, '99.00', ['type' => 'cart']);
        $address = $f->insert('tl_iso_address', ['tstamp' => time(), 'ptable' => 'tl_iso_product_collection', 'pid' => $first, 'lastname' => 'Mustermann']);
        $this->connection->update('tl_iso_product_collection', ['billing_address_id' => $address], ['id' => $first]);
        $f->insert('tl_iso_product_collection_item', ['tstamp' => time(), 'pid' => $first, 'type' => 'product', 'identifier' => 'tl_iso_product.'.$product, 'label' => 'Shirt', 'sku' => 'S', 'quantity' => 2, 'price' => '10.10', 'configuration' => serialize(['engraving' => 'Secret text']), 'price_data' => json_encode(['unit_price' => 5.05, 'quantity' => 2, 'total_price' => 10.1])]);

        // Like an order of the shop: the tax_free_* columns stay 0
        $f->insert('tl_iso_product_collection_item', ['tstamp' => time(), 'pid' => $first, 'type' => 'total', 'sorting' => 2, 'quantity' => 1, 'price' => '10.10', 'price_data' => json_encode(['unit_price' => 10.1, 'quantity' => 1, 'total_price' => 10.1, 'calculated_taxes' => ['1' => ['id' => '1', 'amount' => 1.6126, 'tax_rate' => 19, 'price' => 8.4874, 'label' => '19% VAT', 'number' => 1]]])]);

        $list = $runner->call('order_list', ['from' => '2001-02-03', 'to' => '2001-02-03', 'filters' => ['order_status' => 'mcp_smoke']]);

        $runner->assert([$second, $first] === $runner->idsOf($list->data), 'order_list shows submitted orders of a day, no carts'.$this->message($list));
        $runner->assert('not_found' === $this->error($runner->call('order_get', ['id' => $cart])), 'order_get does not show carts');
        $runner->assert('validation_failed' === $this->error($runner->call('order_list', ['from' => '03.02.2001'])), 'order_list refuses an invalid date');

        $before = $this->config->get();

        try {
            $this->config->save($before
                ->with(['order_customer_data' => false]));

            $hidden = $runner->call('order_get', ['id' => $first]);
            $json = (string) json_encode([$hidden->data, $list->data]);

            $runner->assert(!$hidden->isError && $product === ($hidden->data['items'][0]['product_id'] ?? null) && !str_contains($json, 'Mustermann') && !str_contains($json, 'ecret'), 'order_get returns the items and hides customer data by default'.$this->message($hidden));

            $runner->assert('8.49' === ($hidden->data['net_total'] ?? null) && [['label' => '19% VAT', 'rate' => 19.0, 'amount' => '1.61']] === ($hidden->data['taxes'] ?? null), 'order_get returns the net total and the taxes');
            $runner->assert(['5.05', '10.10'] === [$hidden->data['items'][0]['unit_price'] ?? null, $hidden->data['items'][0]['total_price'] ?? null], 'order_get tells the unit price from the price of all pieces');

            $this->config->save($before
                ->with(['order_customer_data' => true]));

            $shown = $runner->call('order_get', ['id' => $first]);
            $runner->assert('Mustermann' === ($shown->data['billing_address']['lastname'] ?? null) && 'Secret note' === ($shown->data['notes'] ?? null) && !str_contains((string) json_encode($shown->data), 'secret-payment'), 'order_get returns customer data once enabled, but no payment data'.$this->message($shown));
        } finally {
            $this->config->save($before);
        }

        $period = ['from' => '2001-02-01', 'to' => '2001-02-28', 'group_by' => 'month', 'filters' => ['order_status' => 'mcp_smoke']];
        $statistics = $runner->call('order_statistics', $period)->data;

        $runner->assert('30.30' === ($statistics['totals'][0]['total'] ?? null) && 2 === ($statistics['totals'][0]['orders'] ?? null) && '2001-02' === ($statistics['by_month'][0]['period'] ?? null), 'order_statistics sums the orders of a period');
        $runner->assert(\array_key_exists('net_total', $statistics['totals'][0] ?? []) && null === $statistics['totals'][0]['net_total'], 'order_statistics gives no net total if an order has no tax data');
        $runner->assert('permission_denied' === $this->error($runner->call('product_delete', ['id' => $product, 'dry_run' => true])), 'product_delete refuses a product that was ordered');

        $run = fn (mixed $user, \Closure $checks): mixed => $this->securityContext->runAs($user, static fn (): mixed => $checks(new SmokeRunner($runner->registry, $runner->executor, new ToolContext($user, 'smoke_test'))));

        $run(
            $f->editor('orders', $page, ['iso_orders'], groupFields: ['iso_configs' => serialize([$config])]),
            function (SmokeRunner $as) use ($runner, $first, $second, $period): void {
                $runner->assert([$first] === $runner->idsOf($as->call('order_list', ['from' => $period['from'], 'to' => $period['to'], 'filters' => $period['filters']])->data) && 'not_found' === $this->error($as->call('order_get', ['id' => $second])) && ['10.10', '8.49'] === array_values(array_intersect_key($as->call('order_statistics', $period)->data['totals'][0] ?? [], ['total' => 0, 'net_total' => 0])), 'orders and revenue (editor) are limited to the allowed shop configurations');
            },
        );

        $group = $f->insert('tl_member_group', ['tstamp' => time(), 'name' => 'MCP smoke '.$f->suffix]);

        $run(
            $f->editor('memberorders', $page, ['iso_orders'], groupFields: ['iso_member_groups' => serialize([$group])]),
            function (SmokeRunner $as) use ($runner, $first): void {
                $runner->assert('not_found' === $this->error($as->call('order_get', ['id' => $first])), 'guest orders are hidden from editors limited to member groups');
            },
        );

        $run(
            $f->editor('noorders', $page, ['iso_products']),
            function (SmokeRunner $as) use ($runner): void {
                $runner->assert('permission_denied' === $this->error($as->call('order_list')) && 'permission_denied' === $this->error($as->call('order_statistics')), 'orders without the module are denied');
            },
        );

        // The product is deleted later, which Isotope refuses for ordered products
        $this->connection->delete('tl_iso_product_collection_item', ['pid' => $first]);
        $this->guard->forgetDecisions('tl_iso_product');
    }

    /**
     * @param list<string> $attributes
     * @param list<string> $variant
     */
    private function type(string $name, array $attributes, array $variant, bool $advanced = false): int
    {
        $config = static function (array $names): string {
            $result = [];

            foreach ($names as $i => $field) {
                $result[$field] = ['enabled' => '1', 'name' => $field, 'legend' => 'general_legend', 'position' => $i + 1, 'mandatory' => ''];
            }

            return serialize($result);
        };

        return $this->fixtures->insert('tl_iso_producttype', [
            'tstamp' => time(),
            'name' => 'MCP smoke '.$name.' '.$this->fixtures->suffix,
            'attributes' => $config($attributes),
            'variants' => [] === $variant ? 0 : 1,
            'variant_attributes' => $config($variant),
            'prices' => $advanced ? 1 : 0,
        ]);
    }

    private function count(int $type): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_iso_product WHERE type = ?', [$type]);
    }

    private function versions(int $id): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_version WHERE fromTable = 'tl_iso_product' AND pid = ?", [$id]);
    }

    private function id(ToolOutcome $outcome): int
    {
        return $outcome->isError ? 0 : (int) ($outcome->data['id'] ?? 0);
    }

    private function error(ToolOutcome $outcome): string|null
    {
        return $outcome->isError ? (string) ($outcome->data['error'] ?? '') : null;
    }

    private function message(ToolOutcome $outcome): string
    {
        return $outcome->isError ? ' ['.($outcome->data['message'] ?? '').']' : '';
    }
}
