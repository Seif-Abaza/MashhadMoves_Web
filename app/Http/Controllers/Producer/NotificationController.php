<?php

namespace App\Http\Controllers\Producer;

use App\Http\Controllers\Controller;
use App\Models\Notification;

class NotificationController extends Controller
{
    public function index()
    {
        $data = Notification::forProducer(Producer_Data()['id'])
            ->orderBy('id', 'desc')
            ->paginate(15);

        return view('producer.notification.index', compact('data'));
    }

    public function read(int $id)
    {
        Notification::forProducer(Producer_Data()['id'])
            ->where('id', $id)
            ->update(['is_read' => 1]);

        return response()->json(['status' => 200]);
    }

    public function readAll()
    {
        Notification::forProducer(Producer_Data()['id'])->update(['is_read' => 1]);

        return response()->json(['status' => 200]);
    }
}
