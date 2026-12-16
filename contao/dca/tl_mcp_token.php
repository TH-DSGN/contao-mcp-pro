<?php

declare(strict_types=1);

use Contao\DC_Table;

/*
 * Personal API tokens. Only the SHA-256 hash of a token is stored; the token
 * itself is shown exactly once when it is created.
 */
$GLOBALS['TL_DCA']['tl_mcp_token'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'pid' => 'index',
                'token_hash' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'pid' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'name' => ['sql' => ['type' => 'string', 'length' => 128, 'default' => '']],
        'token_hash' => ['sql' => ['type' => 'string', 'length' => 64, 'fixed' => true, 'default' => '']],
        'token_hint' => ['sql' => ['type' => 'string', 'length' => 16, 'default' => '']],
        'created_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'expires_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'last_used_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'revoked_at' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
    ],
];
