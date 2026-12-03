<?php

namespace App\Http\Middleware;

use App\BaseApiTestCase;
use App\Models\User\Role;
use App\Models\User\RoleKeys;
use App\Models\User\User;

class LogViewerAccessTest extends BaseApiTestCase
{
    public function testItRedirectsToLoginIfWebRequestNotLoggedIn()
    {
        $this->get('log-viewer')
            ->assertRedirect();
    }

    public function testTheUserCanAccessTheLogViewerIfTheyAreWebTeam()
    {
        $user = User::factory()->create();
        $user->roles()->sync([Role::idFromKey(RoleKeys::WEB_TEAM)]);

        $this->actingAs($user)
            ->get('log-viewer')
            ->assertOk();
    }

    public function testTheUserCanNotAccessTheLogViewerIfTheyAreNotWebTeam()
    {
        $user = User::factory()->create();
        $user->roles()->sync([Role::idFromKey(RoleKeys::OPERATIONS_TEAM)]);

        $this->actingAs($user)
            ->get('log-viewer')
            ->assertForbidden();
    }
}
