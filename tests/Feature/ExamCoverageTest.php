<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Topic;
use App\Support\ExamCoverage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_shortfalls_list_subjects_without_enough_published_questions(): void
    {
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 3]);
        Question::factory()->published()->create(['topic_id' => $topic->id]);
        Question::factory()->create([
            'topic_id' => $topic->id,
            'status' => 'draft',
        ]);

        $shortfalls = ExamCoverage::shortFalls($exam);

        $this->assertCount(1, $shortfalls);
        $this->assertSame([
            'subject' => $topic->subject->name,
            'required' => 3,
            'available' => 1,
        ], $shortfalls->first());
    }

    public function test_no_shortfall_when_enough_questions_are_published(): void
    {
        $topic = Topic::factory()->create();
        $exam = Exam::factory()->create();
        $exam->subjects()->attach($topic->subject_id, ['question_count' => 2]);
        Question::factory()->published()->count(2)->create(['topic_id' => $topic->id]);

        $this->assertCount(0, ExamCoverage::shortFalls($exam));
    }
}
