<?php

namespace App\Jobs\Acars;

use App\BaseUnitTestCase;
use App\Services\Acars\PdcService;
use Mockery;

class ExpirePdcRequestsTest extends BaseUnitTestCase
{
    public function testItExpiresStaleRequests()
    {
        $service = Mockery::mock(PdcService::class);
        $service->expects('expireStaleRequests');

        (new ExpirePdcRequests)->handle($service);
    }
}
