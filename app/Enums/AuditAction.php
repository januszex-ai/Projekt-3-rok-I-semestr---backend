<?php

namespace App\Enums;

/**
 * Actions recorded in the audit log (CLAUDE.md section 8). Stored as `audit_logs.action`.
 */
enum AuditAction: string
{
    /** Report status changed (ChangeReportStatus, B026/B027/B044/B047). */
    case ReportStatusChanged = 'report.status_changed';

    /** Report (re)assigned to an officer (B044). */
    case ReportAssigned = 'report.assigned';

    /** Assignee removed from an open report because their account was deactivated (B058). */
    case ReportUnassigned = 'report.unassigned';

    /** User role changed by an admin (B058). */
    case UserRoleChanged = 'user.role_changed';

    /** User account activated or deactivated by an admin (B058). */
    case UserActivationChanged = 'user.activation_changed';

    /** Category created by an admin (B059). */
    case CategoryCreated = 'category.created';

    /** Category changed (name, icon, active flag) by an admin (B059). */
    case CategoryUpdated = 'category.updated';
}
