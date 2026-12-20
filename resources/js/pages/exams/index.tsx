import { Head, Link, router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import type { Auth } from '@/types';
import type { ExamRow } from '@/types/exam';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import examRoutes from '@/routes/exams';

export default function ExamsIndex({ exams }: { exams: ExamRow[] }) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const isAdmin = auth.user.role === 'admin';

    function changeStatus(exam: ExamRow, action: 'publish' | 'unpublish') {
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

    function remove(exam: ExamRow) {
        if (confirm(`Delete "${exam.title}"? This cannot be undone.`)) {
            router.delete(examRoutes.destroy(exam.id).url, {
                preserveScroll: true,
                onSuccess: () => router.flushAll(),
            });
        }
    }

    const questionTotal = (exam: ExamRow) =>
        exam.subjects.reduce((sum, s) => sum + s.pivot.question_count, 0);

    return (
        <>
            <Head title="Exams" />
            <div className="space-y-4 p-4">
                <div className="flex items-center justify-between">
                    <h1 className="text-xl font-semibold">Exams</h1>
                    <Button asChild>
                        <Link href={examRoutes.create()}>New exam</Link>
                    </Button>
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Exam</TableHead>
                            <TableHead>Board exam</TableHead>
                            <TableHead>Duration</TableHead>
                            <TableHead>Passing</TableHead>
                            <TableHead>Questions</TableHead>
                            <TableHead>Attempts</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {exams.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={8}
                                    className="text-center text-muted-foreground"
                                >
                                    No exams yet.
                                </TableCell>
                            </TableRow>
                        )}
                        {exams.map((exam) => (
                            <TableRow key={exam.id}>
                                <TableCell>
                                    <Link
                                        href={examRoutes.edit(exam.id)}
                                        className="hover:underline"
                                    >
                                        {exam.title}
                                    </Link>
                                    <div className="text-xs text-muted-foreground">
                                        {exam.level}
                                    </div>
                                </TableCell>
                                <TableCell>{exam.board_exam.name}</TableCell>
                                <TableCell>
                                    {exam.duration_minutes} min
                                </TableCell>
                                <TableCell>
                                    {Number(exam.passing_score)}%
                                </TableCell>
                                <TableCell>{questionTotal(exam)}</TableCell>
                                <TableCell>{exam.attempts_count}</TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            exam.is_published
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {exam.is_published
                                            ? 'Published'
                                            : 'Draft'}
                                    </Badge>
                                </TableCell>
                                <TableCell className="space-x-1 text-right whitespace-nowrap">
                                    <Button asChild size="sm" variant="ghost">
                                        <Link href={examRoutes.edit(exam.id)}>
                                            {exam.is_published
                                                ? 'View'
                                                : 'Edit'}
                                        </Link>
                                    </Button>
                                    {isAdmin && (
                                        <>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    changeStatus(
                                                        exam,
                                                        exam.is_published
                                                            ? 'unpublish'
                                                            : 'publish',
                                                    )
                                                }
                                            >
                                                {exam.is_published
                                                    ? 'Unpublish'
                                                    : 'Publish'}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="text-destructive"
                                                disabled={
                                                    exam.attempts_count > 0
                                                }
                                                title={
                                                    exam.attempts_count > 0
                                                        ? 'Has attempts'
                                                        : undefined
                                                }
                                                onClick={() => remove(exam)}
                                            >
                                                Delete
                                            </Button>
                                        </>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </>
    );
}

ExamsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Exams',
            href: examRoutes.index(),
        },
    ],
};
