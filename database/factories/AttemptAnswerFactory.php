<?php

namespace Database\Factories;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Choice;
use App\Models\Question;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\Sequence;

/**
 * @extends Factory<AttemptAnswer>
 */
class AttemptAnswerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attempt_id' => Attempt::factory(),
            'question_id' => Question::factory()->published(),
            'choice_id' => null,
            'is_correct' => null,
            'answered_at' => null,
            'position' => 1,
        ];
    }

    public function positioned(): static
    {
        return $this->sequence(fn (Sequence $sequence) => [
            'position' => $sequence->index + 1,
        ]);
    }

    public function answeredWith(Choice $choice, bool $graded = false): static
    {
        return $this->state(fn () => [
            'question_id' => $choice->question_id,
            'choice_id' => $choice->id,
            'is_correct' => $graded ? $choice->is_correct : null,
            'answered_at' => now(),
        ]);
    }
}
