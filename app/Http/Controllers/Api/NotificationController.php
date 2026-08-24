<?php

namespace App\Http\Controllers\Api;

use App\Models\CrmNotification;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    public function index(Request $request)
    {
        $query=CrmNotification::where('user_id',$request->user()->id)
            ->when($request->boolean('unread'),fn($q)=>$q->whereNull('read_at'))
            ->latest();
        $limit=min(max((int)$request->integer('limit',20),1),100);
        return $this->success([
            'items'=>$query->limit($limit)->get(),
            'unread_count'=>CrmNotification::where('user_id',$request->user()->id)->whereNull('read_at')->count(),
        ],'Notifications retrieved successfully.');
    }

    public function markRead(Request $request,int $id)
    {
        $notification=CrmNotification::where('user_id',$request->user()->id)->find($id);
        if(!$notification)return $this->failure('Notification not found.',404);
        $notification->update(['read_at'=>now()]);
        return $this->success($notification,'Notification marked as read.');
    }

    public function markAllRead(Request $request)
    {
        CrmNotification::where('user_id',$request->user()->id)->whereNull('read_at')->update(['read_at'=>now()]);
        return $this->success(null,'All notifications marked as read.');
    }
}
