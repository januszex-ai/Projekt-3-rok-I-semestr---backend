<?php

namespace App\Enums;

enum PhotoType: string
{
    /** Photo attached by the author when submitting the report. */
    case Report = 'report';

    /** Photo of the fixed fault, attached by staff when resolving the report (B047). */
    case AfterFix = 'after_fix';
}
