<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAnswerRequest;
use App\Models\Answer;
use App\Services\Answers\AnswerService;
use App\Services\Answers\Question;
use App\Services\Usage\UsageReporter;
use Generator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\StreamedEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AnswerController extends Controller
{
    public function __construct(
        private AnswerService $answers,
        private UsageReporter $usage,
    ) {}

    /**
     * Streams server-sent events when the client asks for text/event-stream, otherwise replies with JSON.
     */
    public function store(StoreAnswerRequest $request): JsonResponse|StreamedResponse
    {
        $question = new Question($request->validated('question'), $request->validated('document_ids') ?? []);

        if (! $request->accepts('application/json') || in_array('text/event-stream', $request->getAcceptableContentTypes(), true)) {
            return $this->stream($question);
        }

        return response()->json(['data' => $this->present($this->answers->answer($question))], 201);
    }

    private function stream(Question $question): StreamedResponse
    {
        $pieces = $this->answers->stream($question);

        // Run up to the first piece now, while an exceeded budget or an outage can still set the status code.
        $pieces->current();

        return response()->eventStream(fn (): Generator => $this->events($pieces), endStreamWith: null);
    }

    /**
     * @param  Generator<int, string, mixed, Answer>  $pieces
     * @return Generator<int, StreamedEvent>
     */
    private function events(Generator $pieces): Generator
    {
        try {
            while ($pieces->valid()) {
                yield new StreamedEvent('delta', ['text' => $pieces->current()]);

                $pieces->next();
            }

            yield new StreamedEvent('answer', $this->present($pieces->getReturn()));
        } catch (Throwable $exception) {
            report($exception);

            yield new StreamedEvent('error', ['message' => 'The answer could not be completed. Discard the text received so far.']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Answer $answer): array
    {
        return [
            'id' => $answer->id,
            'outcome' => $answer->outcome->value,
            'text' => $answer->text,
            'citations' => $answer->citations,
            'from_cache' => $answer->from_cache,
            'usage' => $this->usage->forRequest($answer->request_id),
        ];
    }
}
