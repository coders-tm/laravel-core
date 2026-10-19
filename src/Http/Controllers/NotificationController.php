<?php

namespace Coderstm\Http\Controllers;

use Coderstm\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $notification = Notification::query();

        if ($request->has('filter') && ! empty($request->filter)) {
            $notification->where('label', 'like', "%{$request->filter}%");
            $notification->orWhere('type', 'like', "%{$request->filter}%");
        }

        if ($request->input('deleted') ? $request->boolean('deleted') : false) {
            $notification->onlyTrashed();
        }

        $notification = $notification->orderBy(optional($request)->sortBy ?? 'created_at', optional($request)->direction ?? 'desc')
            ->paginate(optional($request)->rowsPerPage ?? 15);

        return new ResourceCollection($notification);
    }

    public function store(Request $request)
    {
        abort(403, 'Template creation is disabled. Notification templates are managed via system seeders.');
    }

    public function show(Notification $notification)
    {
        return response()->json($notification, 200);
    }

    public function update(Request $request, Notification $notification)
    {
        $rules = [
            'label' => 'sometimes|required|string|max:255',
            'type' => 'sometimes|required|string|max:100',
            'content' => 'sometimes|required|string',
            'text' => 'sometimes|nullable|string',
            'subject' => 'sometimes|nullable|string|max:255',
            'is_active' => 'sometimes|nullable|boolean',
        ];

        $data = $request->validate($rules);

        $notification->update($data);

        return response()->json([
            'data' => $notification,
            'message' => __('Notification has been updated successfully!'),
        ], 200);
    }

    public function destroy(Notification $notification)
    {
        abort(403, 'Notification templates are core configurations and cannot be deleted.');
    }
}
