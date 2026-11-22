<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminRole;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class SystemUserController extends Controller
{
    public function index(Request $request)
    {
        try {
            $params['roles'] = AdminRole::where('status', 1)->orderBy('name')->get();

            if ($request->ajax()) {
                $query = Admin::with('role');
                if ($request['input_search'] != null) {
                    $search = $request['input_search'];
                    $query->where(function ($q) use ($search) {
                        $q->where('user_name', 'LIKE', "%{$search}%")
                            ->orWhere('email', 'LIKE', "%{$search}%");
                    });
                }

                return DataTables()::of($query->orderBy('id', 'desc'))
                    ->addIndexColumn()
                    ->addColumn('role_name', function ($row) {
                        return $row->role ? $row->role->name : '<span class="text-muted">' . __('label.no_role') . '</span>';
                    })
                    ->addColumn('status', function ($row) {
                        $on = $row->status == 1;
                        return "<div class='d-flex flex-column align-items-center' style='gap:4px;'>
                            <label id='$row->id' class='status-toggle " . ($on ? 'status-on' : 'status-off') . "' onclick='change_status($row->id)'><span class='status-toggle-track'><span class='status-toggle-thumb'></span></span></label>
                            <small id='text_$row->id' class='font-weight-bold " . ($on ? 'text-success' : 'text-danger') . "'>" . ($on ? __('label.active') : __('label.inactive')) . "</small>
                        </div>";
                    })
                    ->addColumn('action', function ($row) {
                        $btn = '<div class="d-flex justify-content-around">';
                        $btn .= '<button type="button" class="edit-delete-btn mr-2 edit_system_user" data-id="' . $row->id . '"><i class="fa-solid fa-pen-to-square fa-xl"></i></button>';
                        $btn .= '<form class="delete-form" method="POST" action="' . route('admin.system-user.destroy', $row->id) . '">
                            <input type="hidden" name="_token" value="' . csrf_token() . '">
                            <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="edit-delete-btn"><i class="fa-solid fa-trash-can fa-xl"></i></button>
                        </form>';
                        $btn .= '</div>';
                        return $btn;
                    })
                    ->rawColumns(['role_name', 'status', 'action'])
                    ->make(true);
            }

            return view('admin.system_user.index', $params);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function create()
    {
        return redirect()->route('admin.system-user.index');
    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_name' => 'required|min:3|max:255|unique:tbl_admin,user_name',
                'email'     => 'required|email|max:255|unique:tbl_admin,email',
                'password'  => 'required|min:6',
                'role_id'   => 'required|exists:tbl_admin_role,id',
                'status'    => 'required|in:0,1',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            Admin::create([
                'user_name' => $request['user_name'],
                'email'     => $request['email'],
                'password'  => Hash::make($request['password']),
                'role_id'   => $request['role_id'],
                'status'    => $request['status'],
            ]);

            return response()->json(['status' => 200, 'success' => __('label.success_add_system_user')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function edit($id)
    {
        try {
            $admin = Admin::findOrFail($id);
            return response()->json([
                'status' => 200,
                'data' => [
                    'id'        => $admin->id,
                    'user_name' => $admin->user_name,
                    'email'     => $admin->email,
                    'role_id'   => $admin->role_id,
                    'status'    => $admin->status,
                ],
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function update($id, Request $request)
    {
        try {
            $admin = Admin::findOrFail($id);
            $validator = Validator::make($request->all(), [
                'user_name' => 'required|min:3|max:255|unique:tbl_admin,user_name,' . $id,
                'email'     => 'required|email|max:255|unique:tbl_admin,email,' . $id,
                'password'  => 'nullable|min:6',
                'role_id'   => 'required|exists:tbl_admin_role,id',
                'status'    => 'required|in:0,1',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $data = [
                'user_name' => $request['user_name'],
                'email'     => $request['email'],
                'role_id'   => $request['role_id'],
                'status'    => $request['status'],
            ];
            if (! empty($request['password'])) {
                $data['password'] = Hash::make($request['password']);
            }
            $admin->update($data);

            return response()->json(['status' => 200, 'success' => __('label.success_edit_system_user')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function destroy($id)
    {
        try {
            if ((int) $id === (int) Auth()->guard('admin')->id()) {
                return redirect()->route('admin.system-user.index')->with('error', __('label.cannot_delete_self'));
            }
            Admin::where('id', $id)->delete();
            return redirect()->route('admin.system-user.index')->with('success', __('label.system_user_delete'));
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function show($id)
    {
        try {
            $admin = Admin::find($id);
            if (! $admin) {
                return response()->json(['status' => 400, 'errors' => __('label.data_not_found')]);
            }

            $admin->status = $admin->status === 1 ? 0 : 1;
            $admin->save();

            return response()->json([
                'status' => 200,
                'success' => __('label.status_changed'),
                'status_code' => $admin->status,
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
}
