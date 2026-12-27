<?php

namespace App\Services\Answers;

use App\Ai\Agents\AnswerAgent;
use App\Enums\AiOperation;
use App\Enums\AnswerOutcome;
use App\Models\Answer;
use App\Services\Models\Embedder;
use App\Services\Models\ModelRouter;
use App\Services\Retrieval\HybridRetriever;
use App\Services\Retrieval\RetrievedChunk;
use App\Services\Safety\OutputGuard;
use App\Services\Usage\RequestId;
use App\Tenancy\CurrentTenant;
use Generator;
use Laravel\Ai\Streaming\Events\TextDelta;

class AnswerService
{
    private const string NOT_FOUND_TEXT = 'Your documents do not contain an answer to this question.';

    public function __construct(
        private Embedder $embedder,
        private HybridRetriever $retriever,
        private AnswerCache $cache,
        private ModelRouter $router,
        private OutputGuard $guard,
    ) {}

    public function answer(Question $question): Answer
    {
        $stream = $this->stream($question);

        // Same code path as streaming, so both kinds of client get the same checks.
        foreach ($stream as $_) {
        }

        return $stream->getReturn();
    }

    /**
     * Yields checked pieces of text as they are ready and returns the stored answer.
     *
     * @return Generator<int, string, mixed, Answer>
     */
    public function stream(Question $question): Generator
    {
        // Read first: if documents change while we work, the answer is filed under the version it was based on.
        $corpusVersion = CurrentTenant::get()->corpus_version;
        $embedding = $this->embedder->embedOne($question->text);
        $cached = $this->cache->find($question, $embedding, $corpusVersion);

        if ($cached !== null) {
            yield $cached->text;

            return $this->store($question, $embedding, $corpusVersion, $cached->outcome, $cached->text, $cached->citations, fromCache: true);
        }

        $chunks = $this->retriever->retrieve(
            $question->text,
            config()->integer('scribe.retrieval.answer_chunks'),
            $question->documentIds,
            $embedding,
        );

        $text = '';

        if ($chunks !== []) {
            foreach ($this->generate($question, $chunks) as $piece) {
                $text .= $piece;

                yield $piece;
            }
        }

        if (trim($text) === '') {
            yield self::NOT_FOUND_TEXT;

            return $this->store($question, $embedding, $corpusVersion, AnswerOutcome::NotFound, self::NOT_FOUND_TEXT, []);
        }

        return $this->store($question, $embedding, $corpusVersion, AnswerOutcome::Answered, trim($text), CitationParser::citations($text, $chunks));
    }

    /**
     * Streams the model's reply a sentence at a time: a link or marker split across two deltas could not be checked.
     *
     * @param  list<RetrievedChunk>  $chunks
     * @return Generator<int, string>
     */
    private function generate(Question $question, array $chunks): Generator
    {
        $sources = SourceFormatter::format($chunks);
        $prompt = $sources."\n\n<question>\n".SourceFormatter::neutralise($question->text)."\n</question>";
        $buffer = '';

        foreach ((new AnswerAgent)->stream($prompt, provider: $this->router->providersFor(AiOperation::Text)) as $event) {
            if (! $event instanceof TextDelta) {
                continue;
            }

            $buffer .= $event->delta;

            if (preg_match('/^(.*(?:[.!?\]]\s|\n))(.*)$/su', $buffer, $parts) === 1) {
                $buffer = $parts[2];

                if (trim($parts[1]) === AnswerAgent::NOT_FOUND) {
                    return;
                }

                yield $this->check($parts[1], $sources, count($chunks));
            }
        }

        if (trim($buffer) !== '' && trim($buffer) !== AnswerAgent::NOT_FOUND) {
            yield $this->check($buffer, $sources, count($chunks));
        }
    }

    private function check(string $text, string $sources, int $sourceCount): string
    {
        return CitationParser::dropUnknown($this->guard->check($text, $sources), $sourceCount);
    }

    /**
     * @param  list<float>  $embedding
     * @param  list<array{marker: int, chunk_id: string, document_id: string, document_title: string, heading: string, excerpt: string}>  $citations
     */
    private function store(
        Question $question,
        array $embedding,
        int $corpusVersion,
        AnswerOutcome $outcome,
        string $text,
        array $citations,
        bool $fromCache = false,
    ): Answer {
        return Answer::create([
            'request_id' => RequestId::current(),
            'question' => $question->text,
            'question_embedding' => $embedding,
            'filters_hash' => $question->filtersHash(),
            'corpus_version' => $corpusVersion,
            'outcome' => $outcome,
            'text' => $text,
            'citations' => $citations,
            'from_cache' => $fromCache,
        ]);
    }
}
