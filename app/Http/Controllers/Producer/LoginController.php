<?php

namespace App\Http\Controllers\Producer;

use App\Http\Controllers\Controller;
use App\Models\Producer;
use App\Services\CrewFilmEntitlementService;
use App\Services\ProducerCastSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Exception;

class LoginController extends Controller
{
    protected $redirectTo = 'producer/login';
    private ProducerCastSyncService $castSync;
    private CrewFilmEntitlementService $crewFilms;
    public function __construct()
    {
        try {
            $this->castSync = new ProducerCastSyncService();
            $this->crewFilms = new CrewFilmEntitlementService();
            $this->middleware('guest:producer', ['except' => 'logout']);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function login(Request $request)
    {
        try {
            return view('producer.login.login');
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
    public function save_login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|min:4',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $requestData = $request->all();
            if (Auth()->guard('producer')->attempt(['email' => $requestData['email'], 'password' => $requestData['password']])) {
                return response()->json(['status' => 200, 'success' => __('label.success_login')]);
            }
            return response()->json(['status' => 400, 'errors' => __('label.error_login')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
    public function signup(Request $request)
    {
        try {
            return view('producer.login.signup');
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    /** Self-service producer registration, reusing the admin creation rules. */
    public function save_signup(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_name'    => 'required|min:2|unique:tbl_producer,user_name',
                'full_name'    => 'required|min:2',
                'type'         => producer_type_validation_rule(),
                'email'        => 'required|email|unique:tbl_producer,email',
                'mobile_number'=> 'required|numeric|unique:tbl_producer,mobile_number',
                'password'     => 'required|min:4|confirmed',
            ]);
            if ($validator->fails()) {
                return response()->json(['status' => 400, 'errors' => $validator->errors()->all()]);
            }

            $producer = Producer::create([
                'user_name'     => $request['user_name'],
                'full_name'     => $request['full_name'],
                'type'          => $request['type'],
                'email'         => $request['email'],
                'mobile_number' => $request['mobile_number'],
                'password'      => Hash::make($request['password']),
                'storage_type'  => Storage_Type(),
                'image'         => '',
                'wallet'        => 0,
                'status'        => 1,
            ]);

            $cast = $this->castSync->sync($producer);
            $this->crewFilms->syncForProducer($producer, $cast);
            Auth()->guard('producer')->login($producer);

            return response()->json(['status' => 200, 'success' => __('label.success_register')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }

    public function logout()
    {
        try {
            Auth()->guard('producer')->logout();
            return redirect()->route('producer.login')->with('success', __('label.logout_successfully'));
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
}
