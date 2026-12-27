<?php

namespace App\Services\Tools;

use App\Ai\Tools\CreateNote;
use App\Ai\Tools\KnowledgeTool;
use App\Ai\Tools\ReadDocument;
use App\Ai\Tools\SearchKnowledge;
use App\Auth\Principal;
use App\Enums\ApprovalStatus;
use App\Models\ToolApproval;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Tools\Request;

/**
 * The tools a principal may use, and the single way to call one from outside the agent loop.
 */
class Toolbox
{
    /**
     * @var list<class-string<KnowledgeTool>>
     */
    private const array TOOLS = [SearchKnowledge::class, ReadDocument::class, CreateNote::class];

    /**
     * Tools without the needed scope are left out, so a model never sees a tool it cannot use.
     *
     * @return list<KnowledgeTool>
     */
    public function availableTo(Principal $principal): array
    {
        return array_values(array_map(
            fn (string $tool): KnowledgeTool => new $tool($principal),
            array_filter(self::TOOLS, fn (string $tool): bool => $principal->can($tool::scope())),
        ));
    }

    public function find(string $name, Principal $principal): ?KnowledgeTool
    {
        foreach (self::TOOLS as $tool) {
            if ($tool::name() === $name) {
                return new $tool($principal);
            }
        }

        return null;
    }

    /**
     * Run the tool, or record a request for approval when the tool needs one.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function call(KnowledgeTool $tool, Principal $principal, array $arguments): string|ToolApproval
    {
        // Reject a bad call now instead of asking a person to review it.
        $arguments = $tool->check($arguments);
        $approval = $tool instanceof Approvable ? $tool->shouldRequestApproval(new Request($arguments)) : null;

        if ($approval === null) {
            return $tool->run($arguments);
        }

        return ToolApproval::create([
            'client_id' => $principal->clientId,
            'user_id' => $principal->userId,
            'scopes' => $principal->scopes,
            'tool' => $tool::name(),
            'arguments' => $arguments,
            'reason' => $approval->reason,
            'status' => ApprovalStatus::Pending,
        ]);
    }
}
