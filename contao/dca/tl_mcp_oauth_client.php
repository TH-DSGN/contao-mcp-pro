<?php

declare(strict_types=1);

use Contao\DC_Table;

/*
 * OAuth clients: cached client ID metadata documents (type "cimd") and
 * dynamically registered clients (type "dcr"). All clients are public clients
 * with PKCE, so there are no client secrets.
 */
$GLOBALS['TL_DCA']['tl_mcp_oauth_client'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'client_id' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'client_id' => ['sql' => ['type' => 'string', 'length' => 255, 'default' => '']],
        'type' => ['sql' => ['type' => 'string', 'length' => 8, 'default' => '']],
        'name' => ['sql' => ['type' => 'string', 'length' => 128, 'default' => '']],
        'redirect_uris' => ['sql' => ['type' => 'text', 'notnull' => false]],
        'created_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'fetched_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'last_used_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
    ],
];
