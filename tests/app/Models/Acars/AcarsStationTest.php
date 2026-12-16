<?php

namespace App\Models\Acars;

use App\BaseFunctionalTestCase;

class AcarsStationTest extends BaseFunctionalTestCase
{
    public function testItIncrementsMessageId()
    {
        $station = AcarsStation::factory()->create(['airfield_id' => 1]);

        $this->assertSame(1, $station->nextMessageId());
        $this->assertSame(2, $station->nextMessageId());
        $this->assertSame(2, $station->refresh()->last_message_id);
    }
}
