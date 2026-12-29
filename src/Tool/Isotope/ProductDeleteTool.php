<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Isotope;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDeleteTool;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class ProductDeleteTool extends EntityDeleteTool
{
    public function getName(): string
    {
        return 'product_delete';
    }

    public function getDescription(): string
    {
        return 'Deletes a product with its variants, or a single variant (stored in the back end undo list). Isotope refuses products that were ordered; unpublish them with product_update instead. Use dry_run first.';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();
        $this->fetchReadable((int) ($arguments['id'] ?? 0));

        return parent::execute($arguments, $context);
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
