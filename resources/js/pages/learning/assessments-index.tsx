import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ClipboardCheck, Plus } from 'lucide-react';

type AssessmentItem = {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    section: string;
    questions_count: number;
    attempts_used: number;
    max_attempts: number;
    url: string;
};

type Props = {
    course: { title: string; slug: string };
    assessments: AssessmentItem[];
    is_admin: boolean;
};

export default function AssessmentsIndex({
    course,
    assessments,
    is_admin,
}: Props) {
    return (
        <>
            <Head title={`${course.title} assessments`} />
            <main className="mx-auto max-w-5xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href={`/courses/${course.slug}`}
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to course
                </Link>
                <header className="mt-5 flex flex-wrap items-end justify-between gap-4 rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 p-6 text-primary-foreground sm:p-8">
                    <div>
                        <div className="flex items-center gap-2 text-sm font-medium text-primary-foreground/80">
                            <ClipboardCheck className="size-4" />
                            Course assessments
                        </div>
                        <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                            {course.title}
                        </h1>
                        <p className="mt-2 text-sm text-primary-foreground/80">
                            Review the available assessments and your attempt
                            limits.
                        </p>
                    </div>
                    {is_admin && (
                        <Link
                            href={`/courses/${course.slug}/assessments/create`}
                            className="inline-flex h-10 items-center gap-2 rounded-xl bg-card px-4 text-sm font-semibold text-primary transition hover:bg-accent"
                        >
                            <Plus className="size-4" />
                            Create assessment
                        </Link>
                    )}
                </header>

                <section className="mt-6 space-y-3">
                    {assessments.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-border bg-card px-6 py-12 text-center">
                            <ClipboardCheck className="mx-auto size-9 text-muted-foreground" />
                            <h2 className="mt-3 text-lg font-semibold text-foreground">
                                No assessments yet
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Assessments for this course will appear here.
                            </p>
                        </div>
                    ) : (
                        assessments.map((assessment) => (
                            <article
                                key={assessment.id}
                                className="flex flex-col gap-4 rounded-2xl border border-border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-6"
                            >
                                <div className="min-w-0">
                                    <p className="text-xs font-semibold tracking-wide text-primary uppercase">
                                        {assessment.section}
                                    </p>
                                    <h2 className="mt-1 text-lg font-semibold text-foreground">
                                        {assessment.title}
                                    </h2>
                                    {assessment.description && (
                                        <p className="mt-1 line-clamp-2 text-sm leading-6 text-muted-foreground">
                                            {assessment.description}
                                        </p>
                                    )}
                                    <p className="mt-3 text-xs text-muted-foreground">
                                        {assessment.questions_count} questions
                                        <span className="mx-2">·</span>
                                        {assessment.attempts_used} attempts
                                        {assessment.max_attempts > 0
                                            ? ` of ${assessment.max_attempts}`
                                            : ' · unlimited'}
                                    </p>
                                </div>
                                <Link
                                    href={assessment.url}
                                    className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-primary px-4 text-sm font-semibold text-primary transition hover:bg-accent"
                                >
                                    Open assessment
                                    <ArrowRight className="size-4" />
                                </Link>
                            </article>
                        ))
                    )}
                </section>
            </main>
        </>
    );
}
