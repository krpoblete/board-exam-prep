<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class QuestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_can_create_question_with_one_correct_choice(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topic = Topic::factory()->create();

        $this->actingAs($user)->post('/questions', [
            'topic_id' => $topic->id,
            'body' => 'Choose the synonym of "brisk".',
            'difficulty' => 'easy',
            'tags' => ['vocabulary'],
            'choices' => [
                [
                    'body' => 'Quick',
                    'is_correct' => true,
                ],
                [
                    'body' => 'Slow',
                    'is_correct' => false,
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas(
            'questions',
            [
                'topic_id' => $topic->id,
                'status' => 'draft',
            ]
        );
        $this->assertDatabaseHas(
            'tags',
            [
                'slug' => 'vocabulary',
            ]
        );
    }

    public function test_question_with_two_correct_choices_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topic = Topic::factory()->create();

        $this->actingAs($user)->post('/questions', [
            'topic_id' => $topic->id,
            'body' => 'Pick one.',
            'difficulty' => 'easy',
            'choices' => [
                [
                    'body' => 'A',
                    'is_correct' => true,
                ],
                [
                    'body' => 'B',
                    'is_correct' => true,
                ],
            ],
        ])->assertSessionHasErrors('choices');
    }

    public function test_question_without_correct_choice_cannot_be_published(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $question = Question::factory()->create();
        $question->choices()->createMany([
            [
                'body' => 'A',
                'is_correct' => false,
            ],
            [
                'body' => 'B',
                'is_correct' => false,
            ],
        ]);

        $this->actingAs($user)->post("/questions/{$question->id}/publish")
            ->assertSessionHasErrors('status');
    }

    public function test_instructor_can_open_question_list(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        Question::factory()->count(3)->create();

        $this->actingAs($user)->get('/questions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/index')
                ->has('questions.data', 3));
    }

    public function test_examinee_cannot_open_question_list(): void
    {
        $user = User::factory()->create(['role' => 'examinee']);

        $this->actingAs($user)->get('/questions')->assertForbidden();
    }

    public function test_edit_page_loads_choices_and_tags(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $question = Question::factory()->create();
        $question->choices()->create([
            'body' => 'A',
            'is_correct' => true,
        ]);

        $this->actingAs($user)->get("/questions/{$question->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/form')
                ->where('question.locked', false)
                ->has('question.choices', 1));
    }

    private function questionWithChoices(array $attrs = []): Question
    {
        $question = Question::factory()->create([
            'status' => 'draft',
            ...$attrs,
        ]);
        $question->choices()->createMany([
            [
                'body' => 'A',
                'is_correct' => true,
            ],
            [
                'body' => 'B',
                'is_correct' => false,
            ],
        ]);

        return $question;
    }

    public function test_bulk_publish_skips_questions_without_valid_choices(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $ready = $this->questionWithChoices();
        $broken = Question::factory()->create(['status' => 'draft']);

        $response = $this->actingAs($user)
            ->post('/questions/bulk-publish', ['ids' => [
                $ready->id,
                $broken->id,
            ]])
            ->assertRedirect();

        $this->assertToast(
            $response,
            'warning',
            'Published 1 question(s). Skipped 1 without two choices and exactly one correct answer.',
        );

        $this->assertSame('published', $ready->fresh()->status->value);
        $this->assertSame('draft', $broken->fresh()->status->value);
    }

    public function test_publish_all_matching_only_touches_drafts_in_the_filter(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topicA = Topic::factory()->create();
        $topicB = Topic::factory()->create();
        $inFilter = $this->questionWithChoices(['topic_id' => $topicA->id]);
        $otherTopic = $this->questionWithChoices(['topic_id' => $topicB->id]);

        $response = $this->actingAs($user)
            ->post('/questions/bulk-publish', [
                'all_matching' => true,
                'status' => 'draft',
                'topic_id' => $topicA->id,
            ]);

        $this->assertToast(
            $response,
            'success',
            'Published 1 question(s).',
        );

        $this->assertSame('published', $inFilter->fresh()->status->value);
        $this->assertSame('draft', $otherTopic->fresh()->status->value);
    }

    public function test_examinee_cannot_bulk_publish(): void
    {
        $user = User::factory()->create(['role' => 'examinee']);
        $question = $this->questionWithChoices();

        $this->actingAs($user)
            ->post('/questions/bulk-publish', ['ids' => [$question->id]])
            ->assertForbidden();
    }

    public function test_bulk_unpublish_returns_published_questions_to_draft(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $published = $this->questionWithChoices(['status' => 'published']);
        $draft = $this->questionWithChoices();

        $response = $this->actingAs($user)
            ->post('/questions/bulk-unpublish', ['ids' => [
                $published->id,
                $draft->id,
            ]]);

        $this->assertToast(
            $response,
            'success',
            'Unpublished 1 question(s).',
        );

        $this->assertSame('draft', $published->fresh()->status->value);
        $this->assertSame('draft', $draft->fresh()->status->value);
    }

    public function test_unpublish_all_matching_only_touches_published_in_the_filter(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topicA = Topic::factory()->create();
        $topicB = Topic::factory()->create();
        $inFilter = $this->questionWithChoices([
            'topic_id' => $topicA->id,
            'status' => 'published',
        ]);
        $otherTopic = $this->questionWithChoices([
            'topic_id' => $topicB->id,
            'status' => 'published',
        ]);

        $response = $this->actingAs($user)
            ->post('/questions/bulk-unpublish', [
                'all_matching' => true,
                'status' => 'published',
                'topic_id' => $topicA->id,
            ]);

        $this->assertToast(
            $response,
            'success',
            'Unpublished 1 question(s).',
        );

        $this->assertSame('draft', $inFilter->fresh()->status->value);
        $this->assertSame('published', $otherTopic->fresh()->status->value);
    }

    public function test_examinee_cannot_bulk_unpublish(): void
    {
        $user = User::factory()->create(['role' => 'examinee']);
        $question = $this->questionWithChoices(['status' => 'published']);

        $this->actingAs($user)
            ->post('/questions/bulk-unpublish', ['ids' => [$question->id]])
            ->assertForbidden();
    }

    public function test_publishing_a_question_flashes_a_toast(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $question = $this->questionWithChoices();

        $response = $this->actingAs($user)->post("/questions/{$question->id}/publish");

        $this->assertToast(
            $response,
            'success',
            'Question published.'
        );
    }

    public function test_unpublish_is_blocked_when_a_published_exam_needs_the_question(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->published()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 2]);
        $questions = Question::factory()->published()->count(2)->create(['topic_id' => $topic->id]);

        $this->actingAs($user)
            ->post("/questions/{$questions[0]->id}/unpublish")
            ->assertSessionHasErrors('status');

        $this->assertSame('published', $questions[0]->fresh()->status->value);
    }

    public function test_unpublish_is_allowed_when_enough_published_questions_remain(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->published()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 2]);
        $questions = Question::factory()->published()->count(3)->create(['topic_id' => $topic->id]);

        $this->actingAs($user)
            ->post("/questions/{$questions[0]->id}/unpublish")
            ->assertSessionHasNoErrors();

        $this->assertSame('draft', $questions[0]->fresh()->status->value);
    }

    public function test_bulk_unpublish_keeps_questions_a_published_exam_needs(): void
    {
        $user = User::factory()->create(['role' => 'instructor']);
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->published()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 2]);
        $questions = Question::factory()->published()->count(3)->create(['topic_id' => $topic->id]);

        $response = $this->actingAs($user)
            ->post('/questions/bulk-unpublish', ['ids' => $questions->pluck('id')->all()]);

        $this->assertToast(
            $response,
            'warning',
            'Unpublished 1 question(s). Kept 2 published because published exams need them.',
        );
        $this->assertSame(2, Question::where('status', 'published')->count());
    }
}
