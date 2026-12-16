<?php

namespace App\Http\Middleware;

use Auth;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;

/**
 * Records the plugin version a user is running, taken from the plugin's user agent.
 */
class UserPluginVersion
{
    private const USER_AGENT_PATTERN = '/^UK Controller Plugin\/(\S+)/';

    public function handle(Request $request, Closure $next)
    {
        if (preg_match(self::USER_AGENT_PATTERN, (string) $request->userAgent(), $matches)) {
            $user = Auth::user();
            if (
                $user->plugin_version !== $matches[1] ||
                $user->plugin_version_updated_at < Carbon::now()->subMinute()
            ) {
                $user->plugin_version = $matches[1];
                $user->plugin_version_updated_at = Carbon::now();
                $user->save();
            }
        }

        return $next($request);
    }
}
