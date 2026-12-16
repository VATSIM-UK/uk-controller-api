<?php

namespace App\Http\Middleware;

use App\BaseApiTestCase;
use Carbon\Carbon;
use TestingUtils\Traits\WithSeedUsers;

class UserPluginVersionTest extends BaseApiTestCase
{
    use WithSeedUsers;

    public function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::now()->startOfSecond());
    }

    public function testItRecordsThePluginVersion()
    {
        $this->makePluginRequest('UK Controller Plugin/6.1.0-beta.2');

        $this->assertSame('6.1.0-beta.2', $this->activeUser()->plugin_version);
        $this->assertEquals(Carbon::now(), $this->activeUser()->plugin_version_updated_at);
    }

    public function testItUpdatesWhenTheVersionChanges()
    {
        $this->setVersion('6.0.0', Carbon::now()->subSeconds(10));

        $this->makePluginRequest('UK Controller Plugin/6.1.0');

        $this->assertSame('6.1.0', $this->activeUser()->plugin_version);
        $this->assertEquals(Carbon::now(), $this->activeUser()->plugin_version_updated_at);
    }

    public function testItRefreshesTheTimestampAfterAMinute()
    {
        $this->setVersion('6.1.0', Carbon::now()->subSeconds(61));

        $this->makePluginRequest('UK Controller Plugin/6.1.0');

        $this->assertEquals(Carbon::now(), $this->activeUser()->plugin_version_updated_at);
    }

    public function testItDoesNotRefreshTheTimestampWithinAMinute()
    {
        $updatedAt = Carbon::now()->subSeconds(30);
        $this->setVersion('6.1.0', $updatedAt);

        $this->makePluginRequest('UK Controller Plugin/6.1.0');

        $this->assertEquals($updatedAt, $this->activeUser()->plugin_version_updated_at);
    }

    public function testItIgnoresOtherUserAgents()
    {
        $this->setVersion('6.1.0', Carbon::now()->subHour());

        $this->makePluginRequest('curl/8.0.0');

        $this->assertSame('6.1.0', $this->activeUser()->plugin_version);
        $this->assertEquals(Carbon::now()->subHour(), $this->activeUser()->plugin_version_updated_at);
    }

    private function makePluginRequest(string $userAgent): void
    {
        $this->withHeader('User-Agent', $userAgent)
            ->makeAuthenticatedApiRequest(self::METHOD_GET, '/authorise')
            ->assertOk();
    }

    private function setVersion(string $version, Carbon $updatedAt): void
    {
        $user = $this->activeUser();
        $user->plugin_version = $version;
        $user->plugin_version_updated_at = $updatedAt;
        $user->save();
    }
}
