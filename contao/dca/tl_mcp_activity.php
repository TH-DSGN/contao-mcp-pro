<?php

declare(strict_types=1);

use Contao\DC_Table;

/*
 * MCP activity log: tool calls and rejected logins. No field contents, no
 * arguments, no tokens. IP addresses are only stored anonymized, and only for
 * rejected logins. Entries are removed after 30 days.
 */
$GLOBALS['TL_DCA']['tl_mcp_activity'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'notDeletable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'tstamp' => 'index',
                'kind,tstamp' => 'index',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'autoincrement' => true]],
        'tstamp' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'kind' => ['sql' => ['type' => 'string', 'length' => 16, 'default' => '']],
        'user_id' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'username' => ['sql' => ['type' => 'string', 'length' => 128, 'default' => '']],
        'auth_method' => ['sql' => ['type' => 'string', 'length' => 16, 'default' => '']],
        'client' => ['sql' => ['type' => 'string', 'length' => 128, 'default' => '']],
        'tool' => ['sql' => ['type' => 'string', 'length' => 128, 'default' => '']],
        'result' => ['sql' => ['type' => 'string', 'length' => 32, 'default' => '']],
        'duration_ms' => ['sql' => ['type' => 'integer', 'unsigned' => true, 'default' => 0]],
        'ip' => ['sql' => ['type' => 'string', 'length' => 64, 'default' => '']],
    ],
];
