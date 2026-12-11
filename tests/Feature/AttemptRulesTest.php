<?php

namespace Tests\Feature;

use App\Enums\AttemptMode;
use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttemptRulesTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $attrs */
    private function attempt(User $user, ?Exam $exam, array $attrs = []): Attempt
    {
        return Attempt::create([
            'user_id' => $user->id,
            'exam_id' => $exam?->id,
            'mode' => $exam ? AttemptMode::Mock : AttemptMode::Practice,
            'started_at' => now(),
            ...$attrs,
        ]);
    }

    public function test_user_cannot_have_two_open_attempts_for_the_same_exam(): void
    {
        $user = User::factory()->create();
        $exam = Exam::factory()->create();
        $this->attempt($user, $exam);

        $this->expectException(QueryException::class);

        $this->attempt($user, $exam);
    }

    public function test_user_can_start_again_after_submitting(): void
    {
        $user = User::factory()->create();
        $exam = Exam::factory()->create();
        $this->attempt($user, $exam, ['submitted_at' => now()]);

        $this->attempt($user, $exam);

        $this->assertSame(2, Attempt::where('user_id', $user->id)->count());
    }

    public function test_different_users_can_each_have_an_open_attempt(): void
    {
        $exam = Exam::factory()->create();
        $this->attempt(User::factory()->create(), $exam);
        $this->attempt(User::factory()->create(), $exam);

        $this->assertSame(2, Attempt::count());
    }

    public function test_practice_attempts_are_not_limited(): void
    {
        $user = User::factory()->create();
        $this->attempt($user, null);
        $this->attempt($user, null);

        $this->assertSame(2, Attempt::whereNull('exam_id')->count());
    }

    public function test_answer_positions_are_unique_within_an_attempt(): void
    {
        $attempt = $this->attempt(User::factory()->create(), Exam::factory()->create());

        AttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => Question::factory()->create()->id,
            'position' => 1,
        ]);

        $this->expectException(QueryException::class);

        AttemptAnswer::create([
            'attempt_id' => $attempt->id,
            'question_id' => Question::factory()->create()->id,
            'position' => 1,
        ]);
    }
}
