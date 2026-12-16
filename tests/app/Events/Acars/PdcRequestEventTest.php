<?php

namespace App\Events\Acars;

use App\BaseFunctionalTestCase;
use App\Models\Acars\AcarsStation;
use App\Models\Acars\PdcRequest;
use Illuminate\Broadcasting\PrivateChannel;
use PHPUnit\Framework\Attributes\DataProvider;

class PdcRequestEventTest extends BaseFunctionalTestCase
{
    public static function eventProvider(): array
    {
        return [
            'requested' => [PdcRequestedEvent::class, 'pdc.requested'],
            'updated' => [PdcUpdatedEvent::class, 'pdc.updated'],
            'closed' => [PdcClosedEvent::class, 'pdc.closed'],
        ];
    }

    #[DataProvider('eventProvider')]
    public function testItBroadcastsTheRequest(string $class, string $name)
    {
        $request = PdcRequest::factory()->create(
            ['acars_station_id' => AcarsStation::factory()->active()->create(['airfield_id' => 1])]
        );
        $event = new $class($request);

        $this->assertEquals([new PrivateChannel('pdc-requests')], $event->broadcastOn());
        $this->assertSame($name, $event->broadcastAs());
        $this->assertSame($request->toPluginArray(), $event->broadcastWith());
        $this->assertSame('high', $event->queue);
    }
}
