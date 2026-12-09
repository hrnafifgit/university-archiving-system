<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Services\AiDecisionSupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * نقاط الجسر الداخلي لمحرك دعم اتخاذ القرار والتحليلات القيادية المتقدمة.
 */
class AiDecisionBridgeController extends Controller
{
    public function __construct(protected AiDecisionSupportService $decisionSupport) {}

    private function aiUser(Request $request): AppUser
    {
        /** @var AppUser $user */
        $user = $request->attributes->get('ai_user');

        return $user;
    }

    public function committee(Request $request): JsonResponse
    {
        return response()->json(
            $this->decisionSupport->committeeBuilder($this->aiUser($request), $request->query())
        );
    }

    public function unitScorecard(Request $request): JsonResponse
    {
        $unitName = trim((string) $request->query('unit_name', ''));

        return response()->json(
            $this->decisionSupport->unitScorecard($this->aiUser($request), $unitName !== '' ? $unitName : null)
        );
    }

    public function recruitmentPriorities(Request $request): JsonResponse
    {
        $unitName = trim((string) $request->query('unit_name', ''));

        return response()->json(
            $this->decisionSupport->recruitmentPriorities($this->aiUser($request), $unitName !== '' ? $unitName : null)
        );
    }

    public function impactSimulator(Request $request): JsonResponse
    {
        return response()->json(
            $this->decisionSupport->decisionImpactSimulator($this->aiUser($request), $request->query())
        );
    }

    public function employeeEvaluation(Request $request): JsonResponse
    {
        $identifier = trim((string) $request->query('identifier', ''));

        return response()->json(
            $this->decisionSupport->employeeDecisionEvaluation($this->aiUser($request), $identifier)
        );
    }
}
