<?php

namespace App\Enums;

enum UserRole: string
{
    case Resident = 'resident';

    case Officer = 'officer';

    case Admin = 'admin';

    public function isStaff(): bool
    {
        return $this === self::Officer || $this === self::Admin;
    }
}
