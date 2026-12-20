<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class SaveExamRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'level' => [
                'required',
                'string',
                'max:100',
            ],
            'duration_minutes' => [
                'required',
                'integer',
                'min:1',
                'max:600',
            ],
            'passing_score' => [
                'required',
                'numeric',
                'min:1',
                'max:100',
            ],
            'subjects' => [
                'required',
                'array',
                'min:1',
            ],
            'subjects.*.subject_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('subjects', 'id')->where('board_exam_id', $this->boardExamId()),
            ],
            'subjects.*.question_count' => [
                'required',
                'integer',
                'min:0',
                'max:500',
            ],
        ];
    }

    abstract protected function boardExamId(): int;
}
