<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool;

/**
 * The fixed error codes a tool may return (briefing, section 5).
 */
enum ErrorCode: string
{
    case NotFound = 'not_found';
    case PermissionDenied = 'permission_denied';
    case FieldNotAllowed = 'field_not_allowed';
    case ValidationFailed = 'validation_failed';
    case ExtensionNotAvailable = 'extension_not_available';
    case McpAccessDenied = 'mcp_access_denied';
    case LicenseInactive = 'license_inactive';
    case Conflict = 'conflict';
    case BlockedByUsage = 'blocked_by_usage';
    case ToolDisabled = 'tool_disabled';
    case InternalError = 'internal_error';
}
