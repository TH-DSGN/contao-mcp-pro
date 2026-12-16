<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Theme;

use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityCreateTool;
use ThDsgn\ContaoMcpBundle\Tool\Entity\EntityDefinition;
use ThDsgn\ContaoMcpBundle\Tool\ToolContext;

final class LayoutCreateTool extends EntityCreateTool
{
    public function getName(): string
    {
        return 'layout_create';
    }

    public function getDescription(): string
    {
        return 'Creates a page layout (tl_layout) in a theme. Place front end modules with "modules" (list of {mod, col, enable}; mod 0 = the page\'s articles). Then assign it to pages with page_update (includeLayout: true, layout: <ID>).';
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $this->prepare();

        // Contao 5.7+ knows classic ("default") and Twig ("modern") layouts; the page
        // template is only optional for the classic type
        if (isset($GLOBALS['TL_DCA']['tl_layout']['fields']['type']) && \is_array($arguments['fields'] ?? null) && !isset($arguments['fields']['type'])) {
            $arguments['fields']['type'] = 'default';
        }

        return parent::execute($arguments, $context);
    }

    protected function createDefinition(): EntityDefinition
    {
        return ThemeEntities::layout();
    }
}
