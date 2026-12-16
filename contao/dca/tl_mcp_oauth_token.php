<?php

declare(strict_types=1);

use Contao\DC_Table;

/*
 * Issued authorization codes, access and refresh tokens. Only SHA-256 hashes
 * of the token identifiers are stored.
 */
$GLOBALS['TL_DCA']['tl_mcp_oauth_token'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'token_hash' => 'unique',
                'client' => 'index',
                'user_id' => 'index',
                'expires_at' => 'index',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'type' => ['sql' => ['type' => 'string', 'length' => 8, 'default' => '']],
        'token_hash' => ['sql' => ['type' => 'string', 'length' => 64, 'fixed' => true, 'default' => '']],
        'client' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'user_id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'access_token_hash' => ['sql' => ['type' => 'string', 'length' => 64, 'fixed' => true, 'default' => '']],
        'expires_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'revoked_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
    ],
];
