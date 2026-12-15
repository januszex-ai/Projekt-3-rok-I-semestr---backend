<?php

namespace App\Enums;

enum AuditAction: string
{
    case ReportStatusChanged = 'report.status_changed';

    case ReportAssigned = 'report.assigned';

    case ReportUnassigned = 'report.unassigned';

    case UserRoleChanged = 'user.role_changed';

    case UserActivationChanged = 'user.activation_changed';

    case CategoryCreated = 'category.created';

    case CategoryUpdated = 'category.updated';
}
