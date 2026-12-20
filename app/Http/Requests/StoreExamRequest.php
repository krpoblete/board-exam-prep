<?php

namespace App\Http\Requests;

use App\Models\Exam;
use Illuminate\Contracts\Validation\ValidationRule;

class StoreExamRequest extends SaveExamRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Exam::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'board_exam_id' => [
                'required',
                'integer',
                'exists:board_exams,id',
            ],
            ...parent::rules(),
        ];
    }

    protected function boardExamId(): int
    {
        return $this->integer('board_exam_id');
    }
}
