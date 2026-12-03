<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Notifications\Http\Resources\NotificationResource;
use App\Modules\Notifications\Models\Notification;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController
{
    use AuthorizesRequests;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Notification::class);

        /** @var User $actor */
        $actor = $request->user();
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $baseQuery = Notification::query()->where('user_id', $actor->id);

        $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

        $paginator = (clone $baseQuery)
            ->when(
                $request->boolean('unread_only'),
                fn (Builder $q) => $q->whereNull('read_at')
            )
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => NotificationResource::collection($paginator->items())->resolve($request),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $this->authorize('markRead', $notification);

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        /** @var User $actor */
        $actor = $request->user();
        $unreadCount = Notification::where('user_id', $actor->id)
            ->whereNull('read_at')
            ->count();

        return ApiResponse::success([
            'notification' => (new NotificationResource($notification))->resolve($request),
            'unread_count' => $unreadCount,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Notification::class);

        /** @var User $actor */
        $actor = $request->user();

        $markedCount = Notification::where('user_id', $actor->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return ApiResponse::success([
            'marked_read_count' => $markedCount,
            'unread_count' => 0,
        ]);
    }
}
