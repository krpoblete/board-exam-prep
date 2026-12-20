<?php

namespace Tests\Feature;

use App\Models\Attempt;
use App\Models\BoardExam;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Subject $subject, array $overrides = []): array
    {
        return [
            'board_exam_id' => $subject->board_exam_id,
            'title' => 'Mock Exam',
            'level' => 'Professional',
            'duration_minutes' => 190,
            'passing_score' => 80,
            'subjects' => [
                [
                    'subject_id' => $subject->id,
                    'question_count' => 2,
                ],
            ],
            ...$overrides,
        ];
    }

    public function test_instructor_can_create_a_draft_exam(): void
    {
        $subject = Subject::factory()->create();

        $response = $this->actingAs($this->user('instructor'))
            ->post('/exams', $this->payload($subject))
            ->assertRedirect();

        $exam = Exam::where('title', 'Mock Exam')->firstOrFail();

        $this->assertFalse($exam->is_published);
        $this->assertDatabaseHas('exam_subjects', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'question_count' => 2,
        ]);
        $this->assertToast($response, 'success', 'Exam created.');
    }

    public function test_examinee_cannot_create_an_exam(): void
    {
        $subject = Subject::factory()->create();

        $this->actingAs($this->user('examinee'))
            ->post('/exams', $this->payload($subject))
            ->assertForbidden();
    }

    public function test_subjects_from_another_board_exam_are_rejected(): void
    {
        $subject = Subject::factory()->create();
        $other = Subject::factory()->create([
            'board_exam_id' => BoardExam::factory()->create()->id,
        ]);

        $this->actingAs($this->user('instructor'))
            ->post('/exams', $this->payload($subject, [
                'subjects' => [
                    [
                        'subject_id' => $other->id,
                        'question_count' => 1,
                    ],
                ],
            ]))
            ->assertSessionHasErrors('subjects.0.subject_id');
    }

    public function test_instructor_can_update_a_draft_exam(): void
    {
        $exam = Exam::factory()->create();
        $subject = Subject::factory()->create(['board_exam_id' => $exam->board_exam_id]);
        $exam->subjects()->attach($subject->id, ['question_count' => 1]);

        $response = $this->actingAs($this->user('instructor'))
            ->put("/exams/{$exam->id}", $this->payload($subject, [
                'title' => 'Renamed',
                'subjects' => [
                    [
                        'subject_id' => $subject->id,
                        'question_count' => 5,
                    ],
                ],
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('exams', [
            'id' => $exam->id,
            'title' => 'Renamed',
        ]);
        $this->assertDatabaseHas('exam_subjects', [
            'exam_id' => $exam->id,
            'subject_id' => $subject->id,
            'question_count' => 5,
        ]);
        $this->assertToast($response, 'success', 'Exam saved.');
    }

    public function test_published_exam_cannot_be_updated(): void
    {
        $exam = Exam::factory()->published()->create();
        $subject = Subject::factory()->create(['board_exam_id' => $exam->board_exam_id]);

        $this->actingAs($this->user('admin'))
            ->put("/exams/{$exam->id}", $this->payload($subject))
            ->assertForbidden();
    }

    public function test_instructor_cannot_publish(): void
    {
        $exam = Exam::factory()->create();

        $this->actingAs($this->user('instructor'))
            ->post("/exams/{$exam->id}/publish")
            ->assertForbidden();
    }

    public function test_instructor_is_blocked_without_question_counts(): void
    {
        $exam = Exam::factory()->create();

        $this->actingAs($this->user('admin'))
            ->post("/exams/{$exam->id}/publish")
            ->assertSessionHasErrors('status');

        $this->assertFalse($exam->fresh()->is_published);
    }

    public function test_publish_is_blocked_when_a_subject_lacks_published_questions(): void
    {
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 3]);
        Question::factory()->published()->count(2)->create(['topic_id' => $topic->id]);

        $this->actingAs($this->user('admin'))
            ->post("/exams/{$exam->id}/publish")
            ->assertSessionHasErrors('status');

        $this->assertFalse($exam->fresh()->is_published);
    }

    public function test_admin_can_publish_and_unpublish_a_covered_exam(): void
    {
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 2]);
        Question::factory()->published()->count(2)->create(['topic_id' => $topic->id]);
        $admin = $this->user('admin');

        $published = $this->actingAs($admin)->post("/exams/{$exam->id}/publish");
        $this->assertToast($published, 'success', 'Exam published.');
        $this->assertTrue($exam->fresh()->is_published);

        $unpublished = $this->actingAs($admin)->post("/exams/{$exam->id}/unpublish");
        $this->assertToast($unpublished, 'success', 'Exam unpublished.');
        $this->assertFalse($exam->fresh()->is_published);
    }

    public function test_admin_can_delete_an_exam_without_attempts(): void
    {
        $exam = Exam::factory()->create();

        $response = $this->actingAs($this->user('admin'))
            ->delete("/exams/{$exam->id}")
            ->assertRedirect('/exams');

        $this->assertToast($response, 'success', 'Exam deleted.');
        $this->assertDatabaseMissing('exams', ['id' => $exam->id]);
    }

    public function test_exam_with_attempts_cannot_be_deleted(): void
    {
        $exam = Exam::factory()->published()->create();
        Attempt::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->user('admin'))
            ->delete("/exams/{$exam->id}")
            ->assertForbidden();
    }

    public function test_staff_can_open_the_exam_list_and_examinees_cannot(): void
    {
        Exam::factory()->count(2)->create();

        $this->actingAs($this->user('instructor'))->get('/exams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('exams/index')
                ->has('exams', 2));

        $this->actingAs($this->user('examinee'))->get('/exams')->assertForbidden();
    }

    public function test_instructor_can_open_a_published_exam_read_only(): void
    {
        $exam = Exam::factory()->published()->create();

        $this->actingAs($this->user('instructor'))->get("/exams/{$exam->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('exams/form')
                ->where('exam.is_published', true));
    }
}
