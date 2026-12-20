import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import React from 'react';
import { toast } from 'sonner';
import { Auth } from '@/types';
import { BoardExamOption, ExamDetail } from '@/types/exam';
import examRoutes from '@/routes/exams';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Input } from '@/components/ui/input';

interface Props {
    exam: ExamDetail | null;
    boardExams: BoardExamOption[];
}

const emptyCounts = (board?: BoardExamOption) =>
    board?.subjects.map((s) => ({
        subject_id: s.id,
        question_count: '0',
    })) ?? [];

export default function ExamForm({ exam, boardExams }: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const isAdmin = auth.user.role === 'admin';
    const locked = exam?.is_published ?? false;
    const firstBoard = boardExams[0];

    const form = useForm({
        board_exam_id: String(exam?.board_exam_id ?? firstBoard?.id ?? ''),
        title: exam?.title ?? '',
        level: exam?.level ?? 'Professional',
        duration_minutes: String(exam?.duration_minutes ?? 190),
        passing_score: String(exam?.passing_score ?? 80),
        subjects: exam
            ? exam.subjects.map((s) => ({
                  subject_id: s.subject_id,
                  question_count: String(s.question_count),
              }))
            : emptyCounts(firstBoard),
    });

    const errors = form.errors as Record<string, string>;
    const board = boardExams.find(
        (b) => String(b.id) === form.data.board_exam_id,
    );
    const total = form.data.subjects.reduce(
        (sum, row) => sum + (Number(row.question_count) || 0),
        0,
    );

    function chooseBoard(value: string) {
        form.setData((data) => ({
            ...data,
            board_exam_id: value,
            subjects: emptyCounts(
                boardExams.find((b) => String(b.id) === value),
            ),
        }));
    }

    function setCount(index: number, value: string) {
        form.setData(
            'subjects',
            form.data.subjects.map((row, i) =>
                i === index
                    ? {
                          ...row,
                          question_count: value,
                      }
                    : row,
            ),
        );
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => router.flushAll(),
            onError: () => toast.error('Please fix the highlighted fields.'),
        };

        if (exam) {
            form.put(examRoutes.update(exam.id).url, options);
        } else {
            form.post(examRoutes.store().url, options);
        }
    }

    function changeStatus(action: 'publish' | 'unpublish') {
        if (!exam) {
            return;
        }

        const route =
            action === 'publish' ? examRoutes.publish : examRoutes.unpublish;

        router.post(
            route(exam.id).url,
            {},
            {
                preserveScroll: true,
                onSuccess: () => router.flushAll(),
                onError: (errs) =>
                    toast.error(errs.status ?? 'Could not change status.'),
            },
        );
    }

    return (
        <>
            <Head title={exam ? 'Edit exam' : 'New exam'} />
            <form onSubmit={submit} className="max-w-3xl space-y-5 p-4">
                {exam && (
                    <div className="flex items-center justify-between rounded-md border p-3 text-sm">
                        <span className="flex items-center gap-2">
                            Status:
                            <Badge variant={locked ? 'default' : 'secondary'}>
                                {locked ? 'Published' : 'Draft'}
                            </Badge>
                        </span>
                        {isAdmin && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    changeStatus(
                                        locked ? 'unpublish' : 'publish',
                                    )
                                }
                            >
                                {locked ? 'Unpublish' : 'Publish'}
                            </Button>
                        )}
                    </div>
                )}
                {locked && (
                    <p className="rounded-md border p-3 text-sm">
                        This exam is published and locked. An admin must
                        unpublish it before it can be edited.
                    </p>
                )}

                <div className="grid grid-cols-2 gap-3">
                    <div className="space-y-1">
                        <label htmlFor="board_exam" className="text-sm">
                            Board exam
                        </label>
                        {exam ? (
                            <p id="board_exam" className="text-sm">
                                {board?.name}
                            </p>
                        ) : (
                            <Select
                                value={form.data.board_exam_id}
                                onValueChange={chooseBoard}
                            >
                                <SelectTrigger
                                    id="board_exam"
                                    className="w-full"
                                >
                                    <SelectValue placeholder="Select board exam" />
                                </SelectTrigger>
                                <SelectContent>
                                    {boardExams.map((b) => (
                                        <SelectItem
                                            key={b.id}
                                            value={String(b.id)}
                                        >
                                            {b.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        {errors.board_exam_id && (
                            <p className="text-sm text-destructive">
                                {errors.board_exam_id}
                            </p>
                        )}
                    </div>
                    <div className="space-y-1">
                        <label htmlFor="level" className="text-sm">
                            Label
                        </label>
                        <Input
                            id="level"
                            value={form.data.level}
                            disabled={locked}
                            onChange={(e) =>
                                form.setData('level', e.target.value)
                            }
                        />
                        {errors.level && (
                            <p className="text-sm text-destructive">
                                {errors.level}
                            </p>
                        )}
                    </div>
                </div>

                <div className="space-y-1">
                    <label htmlFor="title" className="text-sm">
                        Title
                    </label>
                    <Input
                        id="title"
                        value={form.data.title}
                        disabled={locked}
                        onChange={(e) => form.setData('title', e.target.value)}
                    />
                    {errors.title && (
                        <p className="text-sm text-destructive">
                            {errors.title}
                        </p>
                    )}
                </div>

                <div className="grid grid-cols-2 gap-3">
                    <div className="space-y-1">
                        <label htmlFor="duration" className="text-sm">
                            Duration (minutes)
                        </label>
                        <Input
                            id="duration"
                            type="number"
                            min={1}
                            value={form.data.duration_minutes}
                            disabled={locked}
                            onChange={(e) =>
                                form.setData('duration_minutes', e.target.value)
                            }
                        />
                        {errors.duration_minutes && (
                            <p className="text-sm text-destructive">
                                {errors.duration_minutes}
                            </p>
                        )}
                    </div>
                    <div className="space-y-1">
                        <label htmlFor="passing" className="text-sm">
                            Passing score (%)
                        </label>
                        <Input
                            id="passing"
                            type="number"
                            min={1}
                            max={100}
                            value={form.data.passing_score}
                            disabled={locked}
                            onChange={(e) =>
                                form.setData('passing_score', e.target.value)
                            }
                        />
                        {errors.passing_score && (
                            <p className="text-sm text-destructive">
                                {errors.passing_score}
                            </p>
                        )}
                    </div>
                </div>

                <fieldset className="space-y-2">
                    <legend className="text-sm">
                        Questions per subject ({total} total)
                    </legend>
                    {form.data.subjects.map((row, i) => {
                        const subject = board?.subjects.find(
                            (s) => s.id === row.subject_id,
                        );
                        const published = subject?.published ?? 0;
                        const count = Number(row.question_count) || 0;
                        const short = count > published;

                        return (
                            <div key={row.subject_id} className="space-y-1">
                                <div className="flex items-center gap-3">
                                    <label
                                        htmlFor={`subject-${row.subject_id}`}
                                        className="w-56 text-sm"
                                    >
                                        {subject?.name}
                                    </label>
                                    <Input
                                        id={`subject-${row.subject_id}`}
                                        type="number"
                                        min={0}
                                        max={500}
                                        className="w-28"
                                        value={row.question_count}
                                        disabled={locked}
                                        onChange={(e) =>
                                            setCount(i, e.target.value)
                                        }
                                    />
                                    <span
                                        className={`text-sm ${short ? 'text-destructive' : 'text-muted-foreground'}`}
                                    >
                                        {published} published
                                        {short &&
                                            `, needs ${count - published} more`}
                                    </span>
                                </div>
                                {errors[`subjects.${i}.question_count`] && (
                                    <p className="text-sm text-destructive">
                                        {errors[`subjects.${i}.question_count`]}
                                    </p>
                                )}
                                {errors[`subjects.${i}.subject_id`] && (
                                    <p className="text-sm text-destructive">
                                        {errors[`subjects.${i}.subject_id`]}
                                    </p>
                                )}
                            </div>
                        );
                    })}
                    {errors.subjects && (
                        <p className="text-sm text-destructive">
                            {errors.subjects}
                        </p>
                    )}
                </fieldset>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing || locked}>
                        {exam ? 'Save changes' : 'Create exam'}
                    </Button>
                    <Button asChild variant="outline">
                        <Link href={examRoutes.index()}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

ExamForm.layout = {
    breadcrumbs: [
        {
            title: 'Exams',
            href: examRoutes.index(),
        },
        {
            title: 'Exam',
            href: examRoutes.index(),
        },
    ],
};
