<?php

namespace App\Http\Controllers;

use App\Actions\SaveQuestion;
use App\Enums\QuestionStatus;
use App\Http\Requests\StoreQuestionRequest;
use App\Http\Requests\UpdateQuestionRequest;
use App\Models\Choice;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Tag;
use App\Support\ExamCoverage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QuestionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Question::class);

        $questions = $this->filtered($request)
            ->with(['topic.subject', 'tags'])
            ->withCount('choices')
            ->latest()
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('questions/index', [
            'questions' => $questions,
            'filters' => $request->only([
                'q',
                'subject_id',
                'topic_id',
                'tag',
                'status',
                'difficulty',
            ]),
            'subjects' => Subject::with('topics:id,subject_id,name')->get(),
            'tags' => Tag::orderBy('name')->get([
                'id',
                'name',
                'slug',
            ]),
            'bulk' => session('bulk'),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Question::class);

        return Inertia::render('questions/form', [
            'question' => null,
            ...$this->formOptions(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreQuestionRequest $request, SaveQuestion $save): RedirectResponse
    {
        $question = $save->handle($request->validated(), $request->user());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Question created.',
        ]);

        return to_route('questions.edit', $question);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Question $question): Response
    {
        Gate::authorize('update', $question);

        $question->load([
            'topic',
            'choices',
            'tags',
        ]);

        return Inertia::render('questions/form', [
            'question' => [
                'id' => $question->id,
                'subject_id' => $question
                    ->topic
                    ->subject_id,
                'topic_id' => $question
                    ->topic_id,
                'body' => $question
                    ->body,
                'explanation' => $question
                    ->explanation,
                'difficulty' => $question
                    ->difficulty
                    ->value,
                'status' => $question
                    ->status
                    ->value,
                'locked' => $question
                    ->hasAttempts(),
                'tags' => $question
                    ->tags
                    ->pluck('name')
                    ->values(),
                'choices' => $question
                    ->choices
                    ->map(fn (Choice $c): array => [
                        'id' => $c->id,
                        'body' => $c->body,
                        'is_correct' => $c->is_correct,
                    ])
                    ->values(),
            ],
            ...$this->formOptions(),
        ]);
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'subjects' => Subject::with('topics:id,subject_id,name')
                ->orderBy('name')
                ->get([
                    'id',
                    'name',
                ]),
            'tagNames' => Tag::orderBy('name')
                ->pluck('name'),
        ];
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateQuestionRequest $request, Question $question, SaveQuestion $save): RedirectResponse
    {
        $save->handle($request->validated(), $request->user(), $question);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Question saved.',
        ]);

        return back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Question $question): RedirectResponse
    {
        Gate::authorize('delete', $question);
        $question->delete();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Question deleted.',
        ]);

        return to_route('questions.index');
    }

    public function publish(Question $question): RedirectResponse
    {
        Gate::authorize('publish', $question);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Question published.',
        ]);

        if (! $question->hasValidChoices()) {
            throw ValidationException::withMessages([
                'status' => 'A question needs at least two choices and exactly one correct choice to be published.',
            ]);
        }

        $question->update(['status' => QuestionStatus::Published]);

        return back();
    }

    public function unpublish(Question $question): RedirectResponse
    {
        Gate::authorize('unpublish', $question);

        if (ExamCoverage::wouldBreakPublishedExam($question)) {
            throw ValidationException::withMessages([
                'status' => 'A published exam needs this question. Unpublish that exam or publish more questions in this subject first.',
            ]);
        }

        $question->update(['status' => QuestionStatus::Draft]);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Question unpublished.',
        ]);

        return back();
    }

    /** @return Builder<Question> */
    private function filtered(Request $request): Builder
    {
        return Question::query()
            ->when($request->string('q')->toString(), fn ($q, $term) => $q->where('body', 'ilike', "%{$term}%"))
            ->when($request->integer('topic_id'), fn ($q, $id) => $q->where('topic_id', $id))
            ->when($request->integer('subject_id'), fn ($q, $id) => $q->whereHas('topic', fn ($t) => $t->where('subject_id', $id)))
            ->when($request->string('tag')->toString(), fn ($q, $slug) => $q->whereHas('tags', fn ($t) => $t->where('slug', $slug)))
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('difficulty')->toString(), fn ($q, $d) => $q->where('difficulty', $d));
    }

    public function bulkPublish(Request $request): RedirectResponse
    {
        return $this->bulkChange($request, QuestionStatus::Published);
    }

    public function bulkUnpublish(Request $request): RedirectResponse
    {
        return $this->bulkChange($request, QuestionStatus::Draft);
    }

    public function bulkChange(Request $request, QuestionStatus $to): RedirectResponse
    {
        Gate::authorize('viewAny', Question::class);

        $publishing = $to === QuestionStatus::Published;
        $ability = $publishing
            ? 'publish'
            : 'unpublish';
        $from = $publishing
            ? QuestionStatus::Draft
            : QuestionStatus::Published;

        $changed = 0;
        $skipped = 0;
        $blocked = 0;

        $apply = function (Collection $questions) use (&$changed, &$skipped, &$blocked, $to, $publishing, $ability): void {
            foreach ($questions as $question) {
                Gate::authorize($ability, $question);

                if ($question->status === $to) {
                    continue;
                }

                if ($publishing && ! $question->hasValidChoices()) {
                    $skipped++;

                    continue;
                }

                if (! $publishing && ExamCoverage::wouldBreakPublishedExam($question)) {
                    $blocked++;

                    continue;
                }

                $question->update(['status' => $to]);
                $changed++;
            }
        };

        if ($request->boolean('all_matching')) {
            $this->filtered($request)
                ->where('status', $from->value)
                ->with('choices')
                ->chunkById(200, $apply);
        } else {
            $data = $request->validate([
                'ids' => [
                    'required',
                    'array',
                    'min:1',
                    'max:100',
                ],
                'ids.*' => [
                    'integer',
                    'exists:questions,id',
                ],
            ]);

            $apply(Question::with('choices')->whereIn('id', $data['ids'])->get());
        }

        $message = ($publishing ? 'Published' : 'Unpublished')." {$changed} question(s).";

        if ($skipped > 0) {
            $message .= " Skipped {$skipped} without two choices and exactly one correct answer.";
        }

        if ($blocked > 0) {
            $message .= " Kept {$blocked} published because published exams need them.";
        }

        Inertia::flash('toast', [
            'type' => $skipped + $blocked > 0 ? 'warning' : 'success',
            'message' => $message,
        ]);

        return back();
    }
}
