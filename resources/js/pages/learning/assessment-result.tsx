import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Award, Check, X } from 'lucide-react';

type ResultQuestion = {
    question: string;
    selected_answer: string | null;
    correct_answer?: string | null;
    is_correct?: boolean;
};
type Props = {
    course: { title: string; slug: string };
    assessment: { title: string; show_answers: boolean };
    attempt: {
        score: number;
        total: number;
        pct: number;
        passed: boolean;
        is_late: boolean;
        submitted_at: string;
        questions: ResultQuestion[];
        certificate_url: string | null;
    };
};

export default function AssessmentResult({
    course,
    assessment,
    attempt,
}: Props) {
    return (
        <>
            <Head title={`${assessment.title} result`} />
            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href={`/courses/${course.slug}/assessments`}
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to assessments
                </Link>
                <section
                    className={`mt-5 rounded-3xl p-6 text-primary-foreground sm:p-8 ${attempt.passed ? 'bg-gradient-to-br from-primary via-primary/85 to-primary/70' : 'bg-gradient-to-br from-destructive to-destructive/80'}`}
                >
                    <p className="text-sm font-medium text-primary-foreground/80">
                        {course.title}
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                        {assessment.title}
                    </h1>
                    <p className="mt-4 text-lg font-semibold">
                        {attempt.passed
                            ? 'Assessment passed'
                            : 'Assessment not passed'}
                    </p>
                    <p className="mt-1 text-sm text-primary-foreground/80">
                        Score: {attempt.score} / {attempt.total} ({attempt.pct}
                        %)
                    </p>
                    {attempt.is_late && (
                        <p className="mt-2 text-sm text-warning">
                            Submitted after the deadline.
                        </p>
                    )}
                    {attempt.certificate_url && (
                        <Link
                            href={attempt.certificate_url}
                            className="mt-5 inline-flex h-10 items-center gap-2 rounded-xl bg-card px-4 text-sm font-semibold text-primary hover:bg-accent"
                        >
                            <Award className="size-4" />
                            View certificate
                        </Link>
                    )}
                </section>

                {assessment.show_answers && attempt.questions.length > 0 && (
                    <section className="mt-6 space-y-3">
                        <h2 className="text-lg font-semibold text-foreground">
                            Answer review
                        </h2>
                        {attempt.questions.map((question, index) => (
                            <article
                                key={`${index}-${question.question}`}
                                className="rounded-2xl border border-border bg-card p-5 shadow-sm"
                            >
                                <div className="flex items-start gap-3">
                                    <span
                                        className={`mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-full ${question.is_correct ? 'bg-success/10 text-success' : 'bg-destructive/10 text-destructive'}`}
                                    >
                                        {question.is_correct ? (
                                            <Check className="size-4" />
                                        ) : (
                                            <X className="size-4" />
                                        )}
                                    </span>
                                    <div className="min-w-0">
                                        <h3 className="font-semibold text-foreground">
                                            {index + 1}. {question.question}
                                        </h3>
                                        <p className="mt-2 text-sm text-muted-foreground">
                                            Your answer:{' '}
                                            {question.selected_answer ??
                                                'No answer'}
                                        </p>
                                        {!question.is_correct && (
                                            <p className="mt-1 text-sm text-primary">
                                                Correct answer:{' '}
                                                {question.correct_answer ??
                                                    'Unavailable'}
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </article>
                        ))}
                    </section>
                )}
            </main>
        </>
    );
}
