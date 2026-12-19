<?php

namespace App\Http\Controllers;

use App\Services\ActivityNotificationService;
use App\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityNotificationController extends Controller
{
    public function summary(): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['counts' => [], 'total' => 0]);
        }

        $counts = ActivityNotificationService::unreadCountsByTab($user);
        $pendingApprovalsCount = WorkflowService::pendingApprovalsCountForUser($user);

        return response()->json([
            'counts' => $counts,
            'total' => array_sum($counts),
            'pending_approvals_count' => $pendingApprovalsCount,
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['items' => [], 'count' => 0]);
        }

        $tab = trim((string) $request->query('tab', ''));
        $limit = (int) $request->query('limit', 8);

        $items = ActivityNotificationService::unreadItemsForTab($user, $tab, $limit);

        return response()->json([
            'tab' => $tab,
            'items' => $items,
            'count' => $items->count(),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        if (! $user) {
            return response()->json(['marked' => 0]);
        }

        $tab = trim((string) $request->input('tab', ''));
        if ($tab === '') {
            return response()->json(['marked' => 0]);
        }

        $marked = ActivityNotificationService::markTabRead($user, $tab);

        return response()->json([
            'tab' => $tab,
            'marked' => $marked,
        ]);
    }
}
