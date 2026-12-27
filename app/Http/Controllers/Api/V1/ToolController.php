<?php

namespace App\Http\Controllers\Api\V1;

use App\Ai\Tools\KnowledgeTool;
use App\Auth\Principal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CallToolRequest;
use App\Models\ToolApproval;
use App\Services\Tools\Toolbox;
use Illuminate\Http\JsonResponse;
use Illuminate\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Approvable;

/**
 * The same tools as the MCP server, for clients that do their own function calling. The token's scopes decide
 * which tools exist, so these routes have no scope of their own.
 */
class ToolController extends Controller
{
    public function __construct(
        private Toolbox $toolbox,
        private Principal $principal,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (KnowledgeTool $tool): array => [
            'name' => $tool::name(),
            'description' => (string) $tool->description(),
            'input_schema' => JsonSchema::object($tool->schema(...))->toArray(),
            'requires_approval' => $tool instanceof Approvable,
        ], $this->toolbox->availableTo($this->principal))]);
    }

    public function call(CallToolRequest $request, string $name): JsonResponse
    {
        $tool = $this->toolbox->find($name, $this->principal) ?? abort(404, 'No such tool.');
        $result = $this->toolbox->call($tool, $this->principal, $request->validated('arguments') ?? []);

        if ($result instanceof ToolApproval) {
            return response()
                ->json(['data' => ['status' => 'awaiting_approval', 'approval_id' => $result->id]], 202)
                ->header('Location', route('api.tool-approvals.show', $result));
        }

        return response()->json(['data' => ['status' => 'completed', 'result' => $result]]);
    }
}
