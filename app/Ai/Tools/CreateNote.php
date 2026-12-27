<?php

namespace App\Ai\Tools;

use App\Enums\Scope;
use App\Services\Ingestion\DocumentIngestor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Tools\Request;

/**
 * Writes to the knowledge base that later answers are drawn from, so a person approves every call.
 */
class CreateNote extends KnowledgeTool implements Approvable
{
    use InteractsWithApprovals;

    public static function name(): string
    {
        return 'create_note';
    }

    public static function scope(): Scope
    {
        return Scope::NotesWrite;
    }

    public function description(): string
    {
        return "Add a Markdown note to the organization's documents. A person must approve each note before it is saved.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(200)->required(),
            'content' => $schema->string()->description('The note in Markdown.')->max(50_000)->required(),
        ];
    }

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:50000'],
        ];
    }

    protected function needsApproval(Request $request): Approval
    {
        return Approval::required('Saves a new note that everyone in your organization can find.');
    }

    protected function execute(array $arguments): string
    {
        $document = app(DocumentIngestor::class)->fromNote($arguments['title'], $arguments['content']);

        return "Note saved as document {$document->id}.";
    }
}
