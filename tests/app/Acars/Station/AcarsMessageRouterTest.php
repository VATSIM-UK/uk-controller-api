<?php

namespace App\Acars\Station;

use App\Acars\Hoppie\HoppieMessage;
use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;

class AcarsMessageRouterTest extends BaseFunctionalTestCase
{
    public function testItLogsInboundMessages()
    {
        $station = AcarsStation::factory()->active()->create(['airfield_id' => 1]);

        $this->app->make(AcarsMessageRouter::class)
            ->route($station, new HoppieMessage('BAW123', 'telex', 'REQUEST PREDEP CLEARANCE'));

        $this->assertDatabaseHas(
            'acars_messages',
            [
                'message' => 'type=telex&to=EGLL&from=BAW123&packet=REQUEST+PREDEP+CLEARANCE',
                'successful' => true,
                'inbound' => true,
            ]
        );
    }
}
