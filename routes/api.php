<?php

use App\Http\Controllers\Api\Internal\AiStateBridgeController;
use App\Http\Middleware\EnsureAiInternalSecret;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal AI State & Integration API — University Archiving System
|--------------------------------------------------------------------------
|
| نقاط التقاء داخلية موقّعة بـ HMAC بين مشروع AI المستقل وقاعدة بيانات uas_db.
| تبقى الواجهات ومنطق المساعد مفصولين بالكامل في مشروع AI.
|
*/

Route::prefix('internal/ai')
    ->middleware([EnsureAiInternalSecret::class, 'throttle:ai-internal'])
    ->group(function () {
        // Sessions & Messages (reusing existing ai_chat_sessions & ai_chat_messages)
        Route::get('/sessions', [AiStateBridgeController::class, 'listSessions']);
        Route::post('/sessions', [AiStateBridgeController::class, 'ensureSession']);
        Route::get('/sessions/{sessionId}', [AiStateBridgeController::class, 'showSession']);
        Route::patch('/sessions/{sessionId}', [AiStateBridgeController::class, 'renameSession']);
        Route::delete('/sessions/{sessionId}', [AiStateBridgeController::class, 'deleteSession']);
        Route::post('/sessions/{sessionId}/messages', [AiStateBridgeController::class, 'appendMessage']);

        // Short-term Session Memory (ai_session_memory)
        Route::get('/sessions/{sessionId}/memory', [AiStateBridgeController::class, 'getMemory']);
        Route::put('/sessions/{sessionId}/memory', [AiStateBridgeController::class, 'putMemory']);

        // Evaluations & Feedback (ai_feedback)
        Route::post('/feedback', [AiStateBridgeController::class, 'storeFeedback']);
        Route::get('/feedback/summary', [AiStateBridgeController::class, 'feedbackSummary']);

        // Development & Improvement Notes (ai_development_notes)
        Route::get('/development-notes', [AiStateBridgeController::class, 'listDevNotes']);
        Route::post('/development-notes', [AiStateBridgeController::class, 'storeDevNote']);

        // Structured Tool Telemetry (ai_tool_calls)
        Route::post('/tool-calls', [AiStateBridgeController::class, 'storeToolCalls']);
    });
