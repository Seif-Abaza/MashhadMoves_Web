<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\AdminRolePermission;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RoleController extends Controller
{
    public function index(Request $request)
    {
        try {
            $params['roles'] = AdminRole::withCount('admins')->orderBy('id', 'desc')->get();

            if ($request->ajax()) {
                $query = AdminRole::query()->withCount('admins');
                if ($request['input_search'] != null) {
                    $search = $request['input_search'];
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('description', 'LIKE', "%{$search}%");
                    });
                }

                return DataTables()::of($query->orderBy('id', 'desc'))
                    ->addIndexColumn()
                    ->addColumn('system_users', function ($row) {
                        return (int) $row->admins_count;
                    })
                    ->addColumn('is_system_role', function ($row) {
                        return $row->is_system_role == 1
                            ? '<span class="badge badge-primary">' . __('label.yes') . '</span>'
                            : '<span class="badge badge-secondary">' . __('label.no') . '</span>';
                    })
                    ->addColumn('status', function ($row) {
                        $on = $row->status == 1;
                        return "<div class='d-flex flex-column align-items-center' style='gap:4px;'>
                            <label id='$row->id' class='status-toggle " . ($on ? 'status-on' : 'status-off') . "' onclick='change_status($row->id)'><span class='status-toggle-track'><span class='status-toggle-thumb'></span></span></label>
                            <small id='text_$row->id' class='font-weight-bold " . ($on ? 'text-success' : 'text-danger') . "'>" . ($on ? __('label.active') : __('label.inactive')) . "</small>
                        </div>";
                    })
                    ->addColumn('action', function ($row) {
                        if ($row->is_system_role == 1) {
                            return '<span class="text-muted">' . __('label.protected') . '</span>';
                        }
                        $btn = '<div class="d-flex justify-content-around">';
                        $btn .= '<a class="edit-delete-btn mr-2" href="' . route('admin.role.edit', $row->id) . '"><i class="fa-solid fa-pen-to-square fa-xl"></i></a>';
                        $btn .= '<form class="delete-form" method="POST" action="' . route('admin.role.destroy', $row->id) . '">
                            <input type="hidden" name="_token" value="' . csrf_token() . '">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="edit-delete-btn"><i class="fa-solid fa-trash-can fa-xl"></i></button>
                        </form>';
                        $btn .= '</div>';
                        return $btn;
                    })
                    ->rawColumns(['status', 'is_system_role', 'action'])
                    ->make(true);
            }

            return view('admin.role.index', $params);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function create()
    {
        try {
            return view('admin.role.add', [
                'role' => null,
                'modules' => config('permissions.modules'),
                'permissionActions' => config('permissions.actions'),
                'selected' => [],
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name'        => 'required|min:2|max:255|unique:tbl_admin_role,name',
                'description' => 'required|max:255',
                'status'      => 'required|in:0,1',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $role = AdminRole::create([
                'name'        => $request['name'],
                'description' => $request['description'],
                'status'      => $request['status'],
            ]);

            $this->syncPermissions($role->id, $request->input('permissions', []));

            return response()->json(['status' => 200, 'success' => __('label.success_add_role')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function edit($id)
    {
        try {
            $role = AdminRole::findOrFail($id);
            if ($role->is_system_role == 1) {
                return redirect()->route('admin.role.index')->with('error', __('label.system_role_protected'));
            }
            $selected = $role->permissions()->get()->keyBy('module_key');

            return view('admin.role.add', [
                'role' => $role,
                'modules' => config('permissions.modules'),
                'permissionActions' => config('permissions.actions'),
                'selected' => $selected,
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function update($id, Request $request)
    {
        try {
            $role = AdminRole::findOrFail($id);
            if ($role->is_system_role == 1) {
                return response()->json(['status' => 400, 'errors' => __('label.system_role_protected')]);
            }

            $validator = Validator::make($request->all(), [
                'name'        => 'required|min:2|max:255|unique:tbl_admin_role,name,' . $id,
                'description' => 'required|max:255',
                'status'      => 'required|in:0,1',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $role->update([
                'name'        => $request['name'],
                'description' => $request['description'],
                'status'      => $request['status'],
            ]);
            $this->syncPermissions($role->id, $request->input('permissions', []));

            return response()->json(['status' => 200, 'success' => __('label.success_edit_role')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function destroy($id)
    {
        try {
            $role = AdminRole::findOrFail($id);
            if ($role->is_system_role == 1) {
                return redirect()->route('admin.role.index')->with('error', __('label.system_role_protected'));
            }
            if ($role->admins()->count() > 0) {
                return redirect()->route('admin.role.index')->with('error', __('label.role_in_use'));
            }

            $role->permissions()->delete();
            $role->delete();

            return redirect()->route('admin.role.index')->with('success', __('label.role_delete'));
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function show($id)
    {
        try {
            $role = AdminRole::find($id);
            if (! $role) {
                return response()->json(['status' => 400, 'errors' => __('label.data_not_found')]);
            }
            if ($role->is_system_role == 1) {
                return response()->json(['status' => 400, 'errors' => __('label.system_role_protected')]);
            }

            $role->status = $role->status === 1 ? 0 : 1;
            $role->save();

            return response()->json([
                'status' => 200,
                'success' => __('label.status_changed'),
                'status_code' => $role->status,
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    private function syncPermissions(int $roleId, array $permissions): void
    {
        $modules = config('permissions.modules', []);
        $actions = config('permissions.actions', []);

        foreach ($modules as $moduleKey => $moduleActions) {
            $values = [];
            foreach ($actions as $action) {
                $values[$action] = ! empty($permissions[$moduleKey][$action]) ? 1 : 0;
            }
            AdminRolePermission::updateOrCreate(
                ['role_id' => $roleId, 'module_key' => $moduleKey],
                $values
            );
        }
    }
}
