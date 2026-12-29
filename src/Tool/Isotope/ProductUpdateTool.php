<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use Contao\StringUtil;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityServices;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityUpdateTool;
use ThDsgn\ContaoMcpBundle\Tool\Support\WriteSchema;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class ProductUpdateTool extends EntityUpdateTool
{
    public function __construct(
        EntityServices $services,
        private readonly ProductImages $images,
    ) {
        parent::__construct($services);
    }

    public function getName(): string
    {
        return 'product_update';
    }

    public function getDescription(): string
    {
        return 'Changes a product or a variant. The result shows old and new values; use dry_run to confirm price changes with the user first. A field passed for a variant is no longer inherited from the product, unless you pass "inherit" yourself.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        $row = $this->fetchReadable((int) ($arguments['id'] ?? 0));
        $fields = WriteSchema::fieldsArgument($arguments);
        $dryRun = (bool) ($arguments['dry_run'] ?? false);

        if ((int) $row['pid'] > 0 && !\array_key_exists('inherit', $fields)) {
            $inherit = StringUtil::deserialize($row['inherit'], true);
            $own = array_values(array_diff($inherit, array_keys($fields)));

            if (\count($own) !== \count($inherit)) {
                $fields['inherit'] = $own;
            }
        }

        return $this->images
            ->with(
                $fields,
                ProductImages::names($row['images'] ?? null),
                $dryRun,
                fn (array $fields): array => WriteSchema::response($this->services->writer->update(IsotopeEntities::PRODUCT, (int) $row['id'], $fields, $context, $dryRun)),
            )
        ;
    }

    protected function isVisible(array $row): bool
    {
        return '' === (string) ($row['language'] ?? '');
    }

    protected function createDefinition(): EntityDefinition
    {
        return IsotopeEntities::product();
    }
}
