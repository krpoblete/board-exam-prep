<?php

namespace App\Support;

use App\Enums\QuestionStatus;
use App\Models\Exam;
use App\Models\Question;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExamCoverage
{
    /**
     * Whether unpublishing this question would leave a published exam
     * with fewer published questions in its subject that it needs.
     */
    public static function wouldBreakPublishedExam(Question $question): bool
    {
        if ($question->status !== QuestionStatus::Published) {
            return false;
        }

        $subjectId = $question->topic->subject_id;

        $available = Question::query()
            ->where('status', QuestionStatus::Published->value)
            ->whereHas('topic', fn ($topic) => $topic->where('subject_id', $subjectId))
            ->count();

        return Exam::query()
            ->where('is_published', true)
            ->whereHas('subjects', fn ($subjects) => $subjects
                ->where('subjects.id', $subjectId)
                ->where('exam_subjects.question_count', '>', $available - 1))
            ->exists();
    }

    /**
     * Subjects where the exam asks for more questions than are published.
     *
     * @return Collection<int, array{subject: string, required: int, available: int}>
     */
    public static function shortFalls(Exam $exam): Collection
    {
        $available = self::publishedCountsBySubject();

        return DB::table('exam_subjects')
            ->join('subjects', 'subjects.id', '=', 'exam_subjects.subject_id')
            ->where('exam_subjects.exam_id', $exam->id)
            ->orderBy('subjects.name')
            ->get([
                'subjects.id',
                'subjects.name',
                'exam_subjects.question_count',
            ])
            ->map(fn (object $row): array => [
                'subject' => (string) $row->name,
                'required' => (int) $row->question_count,
                'available' => (int) $available->get($row->id, 0),
            ])
            ->filter(fn (array $row): bool => $row['available'] < $row['required'])
            ->values();
    }

    /** @return Collection<array-key, int> */
    private static function publishedCountsBySubject(): Collection
    {
        return DB::table('questions')
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->where('questions.status', QuestionStatus::Published->value)
            ->groupBy('topics.subject_id')
            ->selectRaw('topics.subject_id, count(*) as total')
            ->pluck('total', 'subject_id')
            ->map(fn ($total): int => (int) $total);
    }
}
