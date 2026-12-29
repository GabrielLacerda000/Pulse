<?php

namespace App\Enums;

/**
 * How many days back the dashboard numbers look.
 */
enum DashboardPeriod: int
{
    case WEEK = 7;
    case MONTH = 30;
    case QUARTER = 90;
}
