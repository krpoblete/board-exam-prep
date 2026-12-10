<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTopicRequest;
use App\Http\Requests\UpdateTopicRequest;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TopicController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Topic::class);

        return Inertia::render('topics/index', [
            'subjects' => Subject::with([
                'topics' => fn ($q) => $q
                    ->withCount('questions')
                    ->orderBy('name'),
            ])->get(),
        ]);
    }

    public function store(StoreTopicRequest $request): RedirectResponse
    {
        Topic::create($request->validated());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Topic added.',
        ]);

        return back();
    }

    public function update(UpdateTopicRequest $request, Topic $topic): RedirectResponse
    {
        $topic->update($request->validated());
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Topic renamed.',
        ]);

        return back();
    }

    public function destroy(Topic $topic): RedirectResponse
    {
        Gate::authorize('delete', $topic);
        $topic->delete();
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Topic deleted.',
        ]);

        return back();
    }
}
