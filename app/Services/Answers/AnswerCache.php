<?php

namespace App\Services\Answers;

use App\Enums\AnswerOutcome;
use App\Models\Answer;

/**
 * Reuses the answer to a near-identical question. An answer is only valid for the corpus version it was
 * written against, so any change to the tenant's documents retires all of them at once.
 */
class AnswerCache
{
    /**
     * @param  list<float>  $embedding
     */
    public function find(Question $question, array $embedding, int $corpusVersion): ?Answer
    {
        return Answer::query()
            ->where('corpus_version', $corpusVersion)
            ->where('filters_hash', $question->filtersHash())
            ->where('from_cache', false)
            ->where('outcome', AnswerOutcome::Answered)
            ->where('created_at', '>', now()->subHours(config()->integer('scribe.answer_cache.ttl_hours')))
            ->whereVectorSimilarTo('question_embedding', $embedding, minSimilarity: (float) config('scribe.answer_cache.min_similarity'))
            ->limit(5)
            ->get()
            ->first(fn (Answer $answer): bool => Question::figures($answer->question) === Question::figures($question->text));
    }
}
