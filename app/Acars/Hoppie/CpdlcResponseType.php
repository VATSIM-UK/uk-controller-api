<?php

namespace App\Acars\Hoppie;

enum CpdlcResponseType: string
{
    case WilcoUnable = 'WU';
    case AffirmNegative = 'AN';
    case Roger = 'R';
    case NotRequired = 'NE';
    case Yes = 'Y';
    case No = 'N';
}
