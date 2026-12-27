<?php

namespace App\Http\Controllers\Api\V1;

use App\Auth\Principal;
use App\Http\Controllers\Controller;
use App\Models\ToolApproval;
use Illuminate\Http\JsonResponse;

class ToolApprovalController extends Controller
{
    /**
     * Read only. Decisions are made in the dashboard, so a client cannot approve its own calls.
     */
    public function show(ToolApproval $toolApproval, Principal $principal): JsonResponse
    {
        abort_unless($toolApproval->client_id === $principal->clientId, 404);

        return response()->json(['data' => [
            'id' => $toolApproval->id,
            'tool' => $toolApproval->tool,
            'arguments' => $toolApproval->arguments,
            'status' => $toolApproval->status->value,
            'decision_note' => $toolApproval->decision_note,
            'result' => $toolApproval->result,
        ]]);
    }
}
