<?php

namespace App\Ai\Middleware;

use App\Services\Safety\PersonalDataRedactor;
use Closure;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Wraps every step an agent sends to a provider, so prompts, history and tool results are all covered.
 */
class RedactPersonalData
{
    public function __construct(private PersonalDataRedactor $redactor) {}

    public function handle(PendingStep $step, Closure $next): mixed
    {
        return $next($step->withMessages(array_map($this->redact(...), $step->messages)));
    }

    private function redact(Message $message): Message
    {
        if ($message instanceof UserMessage) {
            return new UserMessage($this->redactor->redact((string) $message->content), $message->attachments);
        }

        if ($message instanceof ToolResultMessage) {
            return new ToolResultMessage($message->toolResults->map(fn (ToolResult $result): ToolResult => new ToolResult(
                $result->id,
                $result->name,
                $result->arguments,
                match (true) {
                    is_string($result->result) => $this->redactor->redact($result->result),
                    is_array($result->result) => $this->redactor->redactArray($result->result),
                    default => $result->result,
                },
                $result->resultId,
                $result->denied,
                $result->failed,
            )));
        }

        // Signed replay blocks must go back unchanged, and the model wrote them from redacted text anyway.
        if ($message instanceof AssistantMessage && $message->replayBlocks === [] && filled($message->content)) {
            return new AssistantMessage($this->redactor->redact((string) $message->content), $message->toolCalls);
        }

        return $message;
    }
}
