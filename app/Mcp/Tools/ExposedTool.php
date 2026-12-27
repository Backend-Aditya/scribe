<?php

namespace App\Mcp\Tools;

use App\Ai\Tools\KnowledgeTool;
use App\Auth\Principal;
use App\Models\ToolApproval;
use App\Services\Safety\PersonalDataRedactor;
use App\Services\Tools\Toolbox;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * Presents one of the application's tools over MCP.
 */
class ExposedTool extends Tool
{
    public function __construct(private KnowledgeTool $tool, private Principal $principal) {}

    public function name(): string
    {
        return $this->tool::name();
    }

    public function title(): string
    {
        return str($this->name())->headline()->toString();
    }

    public function description(): string
    {
        return (string) $this->tool->description();
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }

    /**
     * @return array<string, bool>
     */
    public function annotations(): array
    {
        return ['readOnlyHint' => ! $this->tool instanceof Approvable, 'destructiveHint' => false, 'openWorldHint' => false];
    }

    public function handle(Request $request, Toolbox $toolbox, PersonalDataRedactor $redactor): Response
    {
        $result = $toolbox->call($this->tool, $this->principal, $request->all());

        if ($result instanceof ToolApproval) {
            return Response::text("Waiting for a person to approve this call (approval {$result->id}). Nothing has been saved yet. Do not call the tool again for the same note.");
        }

        // The caller is a model, so the result gets the same redaction as our own prompts.
        return str_starts_with($result, 'Error: ') ? Response::error(substr($result, 7)) : Response::text($redactor->redact($result));
    }
}
