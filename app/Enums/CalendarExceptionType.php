<?php

namespace App\Enums;

enum CalendarExceptionType: string
{
    case Holiday = 'holiday';
    case Unavailable = 'unavailable';
}
