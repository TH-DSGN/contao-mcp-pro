<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['MSC']['mcp_consent_title'] = 'Allow access via MCP';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_intro'] = '"%s" wants to access %s via MCP, with your user account and your permissions.';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_client'] = 'Application';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_client_host'] = 'Publisher';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_registered'] = 'manually registered client';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_redirect'] = 'Redirects to';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_user'] = 'User';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_switch_user'] = 'Not you? Switch user';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_warning'] = 'Only allow access if you have just set up this connection yourself. You can revoke it at any time in the back end under "MCP server".';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_approve'] = 'Allow';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_deny'] = 'Deny';
$GLOBALS['TL_LANG']['MSC']['mcp_consent_error'] = 'Connection not possible';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_disabled'] = 'OAuth sign-in is not enabled on this installation.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_rate_limited'] = 'Too many requests. Please try again in a minute.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_login_required'] = 'Please log in to the Contao back end first.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_pkce_required'] = 'The application does not support PKCE with S256 and cannot connect.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_invalid_resource'] = 'The application wants to connect to a different server.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_unknown_client'] = 'The application is unknown or its redirect URI is not allowed.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_invalid_request'] = 'The request is invalid or has expired. Please start the connection again.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_no_access'] = 'Your user account may not use the MCP server. An administrator can set the "Allow MCP access" permission on the user or one of their groups.';
$GLOBALS['TL_LANG']['MSC']['mcp_oauth_server_error'] = 'An internal error occurred. Details were written to the server log.';
