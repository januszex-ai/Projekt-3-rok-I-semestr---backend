<?php

namespace App\Enums;

enum UserRole: string
{
    /** Resident (default): reports, upvotes, follows, browses the map and statistics. */
    case Resident = 'resident';

    /** City office employee: handles reports in the staff panel. */
    case Officer = 'officer';

    /** Administrator: staff permissions plus users, categories, audit log and heatmap. */
    case Admin = 'admin';

    /**
     * Officers and admins work in the staff panel.
     */
    public function isStaff(): bool
    {
        return $this === self::Officer || $this === self::Admin;
    }
}
