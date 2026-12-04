<?php

namespace App\Http\Controllers\Producer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Producer\UpdateProfileRequest;
use App\Models\Common;
use App\Models\Producer;
use App\Services\CrewFilmEntitlementService;
use App\Services\ProducerCastSyncService;
use Illuminate\Http\Request;
use Exception;

class ProfileController extends Controller
{
    private $folder = "producer";
    public $common;
    private ProducerCastSyncService $castSync;
    private CrewFilmEntitlementService $crewFilms;
    public function __construct()
    {
        $this->common = new Common;
        $this->castSync = new ProducerCastSyncService();
        $this->crewFilms = new CrewFilmEntitlementService();
    }

    public function index(Request $request)
    {
        try {
            $producer = Producer_Data();
            $params['data'] = Producer::where('id', $producer['id'])->first();
            if ($params['data']) {

                $params['data']['image'] = $this->common->getImage($this->folder, $params['data']['image'], 'profile', $params['data']['storage_type']);
                $type_producer = (new Producer)->type_producer;
                $params['type_producer'] = $type_producer;
                return view('producer.profile.index', $params);
            }
            return redirect()->route('producer.logout');
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
    public function store(UpdateProfileRequest $request)
    {
        try {
            $requestData = $request->all();
            if (isset($request['image'])) {
                $requestData['storage_type'] = Storage_Type();
                $requestData['image'] = $this->common->saveImage($request['image'], $this->folder, 'produ_', $requestData['storage_type']);

                $this->common->deleteImageToFolder($this->folder, basename($requestData['old_image']), $requestData['old_storage_type']);
            }
            unset($requestData['old_image'], $requestData['old_storage_type']);

            $user_data = Producer::updateOrCreate(['id' => $requestData['id']], $requestData);
            if (isset($user_data->id)) {
                $producer = $user_data->refresh();
                $cast = $this->castSync->sync($producer);
                $this->crewFilms->syncForProducer($producer, $cast);
                return response()->json(['status' => 200, 'success' => __('label.success_edit_profile')]);
            }
            return response()->json(['status' => 400, 'errors' => __('label.error_edit_profile')]);
        } catch (Exception $e) {
            return response()->json(['status' => 400, 'errors' => $e->getMessage()]);
        }
    }
}
