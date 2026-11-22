<?php

namespace App\Http\Middleware;

use App\Models\AdminRolePermission;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckPermission
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard('admin')->guest()) {
            return $request->ajax() || $request->wantsJson()
                ? response()->json(['status' => 401, 'errors' => __('label.access_denied')], 401)
                : redirect(route('admin.login'));
        }

        $admin = Auth::guard('admin')->user();

        // Administrators without a role (legacy accounts) and the protected
        // system role always retain full access.
        if (empty($admin->role_id)) {
            return $next($request);
        }
        if ($admin->role && $admin->role->is_system_role == 1) {
            return $next($request);
        }
        if ($admin->role && $admin->role->status != 1) {
            return $this->deny($request);
        }

        $routeName = (string) $request->route()->getName();
        $module = $this->resolveModule($routeName);
        if ($module === null) {
            return $next($request);
        }

        $action = $this->resolveAction($request, $routeName);
        if (! $this->allowed($admin->role_id, $module, $action, $request)) {
            return $this->deny($request);
        }

        return $next($request);
    }

    private function deny(Request $request)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['status' => 403, 'errors' => __('label.access_denied')], 403);
        }
        abort(403, __('label.access_denied'));
    }

    private function resolveModule(string $routeName): ?string
    {
        foreach (config('permissions.route_modules', []) as $prefix => $module) {
            if (str_starts_with($routeName, $prefix)) {
                return $module;
            }
        }
        return null;
    }

    private function resolveAction(Request $request, string $routeName): string
    {
        if (str_contains($routeName, '.status')) {
            return 'can_status';
        }
        if (str_contains($routeName, 'sortable')) {
            return 'can_sort';
        }
        if (str_contains($routeName, '.approve') || str_contains($routeName, '.reject')) {
            return 'can_approve';
        }
        if (str_contains($routeName, 'downloadsqlfile') || str_contains($routeName, '.export')) {
            return 'can_export';
        }
        if (str_contains($routeName, '.destroy') || str_contains($routeName, '.delete')) {
            return 'can_delete';
        }

        $method = $request->method();
        if ($method === 'DELETE') {
            return 'can_delete';
        }
        if (in_array($method, ['PUT', 'PATCH'])) {
            return 'can_edit';
        }
        if ($method === 'POST') {
            return (str_contains($routeName, '.update') || str_contains($routeName, '.edit'))
                ? 'can_edit'
                : 'can_create';
        }
        return 'can_view';
    }

    private function allowed(int $roleId, string $module, string $action, Request $request): bool
    {
        $permissions = $request->attributes->get('role_permissions');
        if ($permissions === null) {
            $permissions = AdminRolePermission::where('role_id', $roleId)
                ->get()
                ->keyBy('module_key');
            $request->attributes->set('role_permissions', $permissions);
        }

        $permission = $permissions->get($module);
        if (! $permission) {
            return false;
        }

        $actions = config('permissions.modules.' . $module, []);
        if (! in_array($action, $actions)) {
            $action = 'can_view';
        }

        return (bool) $permission->{$action};
    }
}
