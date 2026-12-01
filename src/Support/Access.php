<?php

namespace Alal\Zkteco\Support;

use Illuminate\Support\Facades\Gate;

/**
 * Optional permission checks for the dashboard.
 *
 * config('zkteco.routes.permissions') maps an action to a Gate ability:
 *
 *   'view'   => 'zkteco.view',    // attendance list, device list / info, live JSON
 *   'sync'   => 'zkteco.sync',    // "Sync today" / "Sync all"
 *   'manage' => 'zkteco.manage',  // add / edit / delete / activate devices
 *
 * null (default) = no check beyond the route middleware. Abilities are
 * checked with Laravel's Gate, so Gate::define(), policies and packages
 * such as spatie/laravel-permission all work.
 */
class Access
{
    public const ACTIONS = ['view', 'sync', 'manage'];

    /** The Gate ability for an action, or null when not restricted. */
    public static function ability(string $action): ?string
    {
        $ability = config("zkteco.routes.permissions.$action");

        return is_string($ability) && $ability !== '' ? $ability : null;
    }

    /** Route middleware for an action, e.g. ['can:zkteco.manage']. */
    public static function middleware(string $action): array
    {
        $ability = static::ability($action);

        return $ability ? ["can:$ability"] : [];
    }

    /** Whether the current user may perform the action (used to hide buttons). */
    public static function allows(string $action): bool
    {
        $ability = static::ability($action);

        return $ability === null || Gate::allows($ability);
    }
}
