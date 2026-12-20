<?php

namespace App\Actions;

use App\Models\Exam;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveExam
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, ?Exam $exam = null): Exam
    {
        return DB::transaction(function () use ($data, $exam): Exam {
            $attrs = Arr::only($data, [
                'title',
                'level',
                'duration_minutes',
                'passing_score',
            ]);

            if ($exam === null) {
                $exam = Exam::create([
                    ...$attrs,
                    'board_exam_id' => $data['board_exam_id'],
                    'is_published' => false,
                ]);
            } else {
                $exam->update($attrs);
            }

            /** @var list<array{subject_id: int, question_count: int}> $rows */
            $rows = $data['subjects'];

            $syncData = [];

            foreach ($rows as $row) {
                $syncData[$row['subject_id']] = ['question_count' => $row['question_count']];
            }

            $exam->subjects()->sync($syncData);

            return $exam;
        });
    }
}
