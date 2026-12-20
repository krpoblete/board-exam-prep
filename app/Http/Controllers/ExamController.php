<?php

namespace App\Http\Controllers;

use App\Actions\SaveExam;
use App\Http\Requests\StoreExamRequest;
use App\Http\Requests\UpdateExamRequest;
use App\Models\BoardExam;
use App\Models\Exam;
use App\Models\Subject;
use App\Support\ExamCoverage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ExamController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        Gate::authorize('manage', Exam::class);

        return Inertia::render('exams/index', [
            'exams' => Exam::query()
                ->with([
                    'boardExam',
                    'subjects',
                ])
                ->withCount('attempts')
                ->orderBy('title')
                ->get(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Exam::class);

        return Inertia::render('exams/form', [
            'exam' => null,
            'boardExams' => $this->boardExamOptions(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreExamRequest $request, SaveExam $save): RedirectResponse
    {
        $exam = $save->handle($request->validated());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Exam created.',
        ]);

        return to_route('exams.edit', $exam);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Exam $exam): Response
    {
        Gate::authorize('manage', Exam::class);
        Gate::authorize('view', $exam);

        $counts = DB::table('exam_subjects')
            ->where('exam_id', $exam->id)
            ->pluck('question_count', 'subject_id');

        return Inertia::render('exams/form', [
            'exam' => [
                'id' => $exam->id,
                'board_exam_id' => $exam->board_exam_id,
                'title' => $exam->title,
                'level' => $exam->level,
                'duration_minutes' => $exam->duration_minutes,
                'passing_score' => $exam->passing_score,
                'is_published' => $exam->is_published,
                // Every subject of the board exam, with 0 for ones not yet attached.
                'subjects' => Subject::query()
                    ->where('board_exam_id', $exam->board_exam_id)
                    ->orderBy('name')
                    ->get(['id'])
                    ->map(fn (Subject $subject): array => [
                        'subject_id' => $subject->id,
                        'question_count' => (int) $counts->get($subject->id, 0),
                    ])
                    ->values(),
            ],
            'boardExams' => $this->boardExamOptions($exam->board_exam_id),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateExamRequest $request, Exam $exam, SaveExam $save): RedirectResponse
    {
        $save->handle($request->validated(), $exam);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Exam saved.',
        ]);

        return back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Exam $exam): RedirectResponse
    {
        Gate::authorize('delete', $exam);

        DB::transaction(function () use ($exam): void {
            $exam->subjects()->detach();
            $exam->questions()->detach();
            $exam->delete();
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Exam deleted.',
        ]);

        return to_route('exams.index');
    }

    public function publish(Exam $exam): RedirectResponse
    {
        Gate::authorize('publish', $exam);

        $total = (int) DB::table('exam_subjects')
            ->where('exam_id', $exam->id)
            ->sum('question_count');

        if ($total === 0) {
            throw ValidationException::withMessages([
                'status' => 'Set a question count for at least one subject before publishing.',
            ]);
        }

        $shortFalls = ExamCoverage::shortFalls($exam);

        if ($shortFalls->isNotEmpty()) {
            $detail = $shortFalls
                ->map(fn (array $row): string => "{$row['subject']} needs {$row['required']} but has {$row['available']}")
                ->implode('; ');

            throw ValidationException::withMessages([
                'status' => "Not enough published questions: {$detail}.",
            ]);
        }

        $exam->update(['is_published' => true]);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Exam published.',
        ]);

        return back();
    }

    public function unpublish(Exam $exam): RedirectResponse
    {
        Gate::authorize('publish', $exam);

        $exam->update(['is_published' => false]);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Exam unpublished.',
        ]);

        return back();
    }

    /** @return list<array{id: int, name: string, subjects: list<array{id: int, name: string, published: int}>}> */
    private function boardExamOptions(?int $onlyBoardExamId = null): array
    {
        $published = ExamCoverage::publishedCountsBySubject();
        $subjects = Subject::query()
            ->orderBy('name')
            ->get([
                'id',
                'board_exam_id',
                'name',
            ])
            ->groupBy('board_exam_id');

        $boards = BoardExam::query()
            ->when($onlyBoardExamId, fn ($query, $id) => $query->whereKey($id))
            ->orderBy('name')
            ->get([
                'id',
                'name',
            ]);

        $options = [];

        foreach ($boards as $board) {
            $boardSubjects = [];

            foreach ($subjects->get($board->id, []) as $subject) {
                $boardSubjects[] = [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'published' => (int) $published->get($subject->id, 0),
                ];
            }

            $options[] = [
                'id' => $board->id,
                'name' => $board->name,
                'subjects' => $boardSubjects,
            ];
        }

        return $options;
    }
}
