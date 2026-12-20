<?php

namespace App\Http\Requests;

use App\Models\Exam;

class UpdateExamRequest extends SaveExamRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $exam = $this->route('exam');

        return $exam instanceof Exam && ($this->user()?->can('update', $exam) ?? false);
    }

    protected function boardExamId(): int
    {
        $exam = $this->route('exam');

        return $exam instanceof Exam
            ? $exam->board_exam_id
            : 0;
    }
}
