<?php

declare(strict_types=1);

use Contao\CoreBundle\DataContainer\PaletteManipulator;

// Stored as char(1) so that an unchecked group value is empty and is skipped
// when Contao merges group permissions into the user.
$GLOBALS['TL_DCA']['tl_user']['fields']['mcp_access'] = [
    'inputType' => 'checkbox',
    'eval' => ['tl_class' => 'clr'],
    'sql' => ['type' => 'string', 'length' => 1, 'fixed' => true, 'default' => ''],
];

PaletteManipulator::create()
    ->addLegend('mcp_legend', 'amg_legend', PaletteManipulator::POSITION_AFTER)
    ->addField('mcp_access', 'mcp_legend', PaletteManipulator::POSITION_APPEND)
    ->applyToPalette('extend', 'tl_user')
    ->applyToPalette('custom', 'tl_user')
;

// Personal API tokens are managed in the "MCP server" module (administrators)
$GLOBALS['TL_DCA']['tl_user']['list']['operations']['mcp_tokens'] = [
    'href' => 'do=mcp_server&tab=tokens',
    'icon' => 'share.svg',
];
