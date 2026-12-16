<?php

declare(strict_types=1);

use ThDsgn\ContaoMcpBundle\Backend\McpServerModule;

// Inherited from user groups like Contao's own permissions
$GLOBALS['TL_PERMISSIONS'][] = 'mcp_access';

$GLOBALS['BE_MOD']['system']['mcp_server'] = [
    'callback' => McpServerModule::class,
];
