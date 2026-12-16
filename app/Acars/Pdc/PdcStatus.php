<?php

namespace App\Acars\Pdc;

enum PdcStatus: string
{
    case Requested = 'requested';
    case Standby = 'standby';
    case ClearanceSent = 'clearance_sent';
    case Acknowledged = 'acknowledged';
    case Voice = 'voice';
    case Expired = 'expired';

    /**
     * Statuses where the pilot is still waiting on ATC.
     */
    public static function pending(): array
    {
        return [self::Requested, self::Standby, self::ClearanceSent];
    }
}
