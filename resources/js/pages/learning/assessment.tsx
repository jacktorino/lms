import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock3 } from 'lucide-react';
import type { FormEvent } from 'react';

type Option = { key: string; text: string };
type Question = { id: number; question: string; options: Option[] };
type Props = {
    course: { title: string; slug: string };
    assessment: {
        id: number;
        title: string;
        description: string | null;
        pass_pct: number;
        due_at: string | null;
        questions: Question[];
    };
    attempts_used: number;
    max_attempts: number;
    can_attempt: boolean;
    reason: string | null;
    attempt_token: string | null;
    submit_url: string;
    is_admin: boolean;
};

export default function AssessmentPage({
    course,
    assessment,
    attempts_used,
    max_attempts,
    can_attempt,
    reason,
    attempt_token,
    submit_url,
    is_admin,
}: Props) {
    const form = useForm({
        attempt_token: attempt_token ?? '',
        answers: {} as Record<string, string>,
    });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post(submit_url);
    }

    return (
        <>
            <Head title={assessment.title} />
            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href={`/courses/${course.slug}/assessments`}
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to assessments
                </Link>
                <header className="mt-5 rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 p-6 text-primary-foreground sm:p-8">
                    <p className="text-sm font-medium text-primary-foreground/80">
                        {course.title}
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                        {assessment.title}
                    </h1>
                    {assessment.description && (
                        <p className="mt-3 max-w-2xl text-sm leading-6 text-primary-foreground/85">
                            {assessment.description}
                        </p>
                    )}
                    <div className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm text-primary-foreground/80">
                        <span className="flex items-center gap-2">
                            <CheckCircle2 className="size-4" />
                            Pass mark: {assessment.pass_pct}%
                        </span>
                        <span>
                            Attempts: {attempts_used}
                            {max_attempts > 0
                                ? ` of ${max_attempts}`
                                : ' · unlimited'}
                        </span>
                        {assessment.due_at && (
                            <span className="flex items-center gap-2">
                                <Clock3 className="size-4" />
                                Due{' '}
                                {new Date(assessment.due_at).toLocaleString()}
                            </span>
                        )}
                    </div>
                </header>

                {is_admin && (
                    <div className="mt-5 rounded-xl border border-info/30 bg-info/10 px-4 py-3 text-sm text-info">
                        {reason}
                    </div>
                )}
                {!can_attempt && !is_admin && (
                    <div className="mt-5 rounded-xl border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-warning">
                        {reason ??
                            'This assessment is not currently available.'}
                    </div>
                )}

                {can_attempt ? (
                    <form onSubmit={submit} className="mt-6 space-y-4">
                        {assessment.questions.map((question, index) => (
                            <fieldset
                                key={question.id}
                                className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                            >
                                <legend className="px-1 text-base leading-6 font-semibold text-foreground">
                                    <span className="mr-2 text-sm font-semibold text-primary">
                                        {index + 1}.
                                    </span>
                                    {question.question}
                                </legend>
                                <div className="mt-3 space-y-2">
                                    {question.options.map((option) => (
                                        <label
                                            key={option.key}
                                            className="flex cursor-pointer items-start gap-3 rounded-xl border border-border p-3 text-sm text-foreground transition hover:border-primary/30 hover:bg-accent/50 has-[:checked]:border-primary has-[:checked]:bg-accent"
                                        >
                                            <input
                                                required
                                                type="radio"
                                                name={`answers[${question.id}]`}
                                                value={option.key}
                                                checked={
                                                    form.data.answers[
                                                        String(question.id)
                                                    ] === option.key
                                                }
                                                onChange={() =>
                                                    form.setData('answers', {
                                                        ...form.data.answers,
                                                        [String(question.id)]:
                                                            option.key,
                                                    })
                                                }
                                                className="mt-0.5 size-4 accent-emerald-800"
                                            />
                                            <span>{option.text}</span>
                                        </label>
                                    ))}
                                </div>
                                {form.errors[`answers.${question.id}`] && (
                                    <p className="mt-2 text-xs font-medium text-destructive">
                                        {form.errors[`answers.${question.id}`]}
                                    </p>
                                )}
                            </fieldset>
                        ))}
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex h-11 items-center justify-center rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                            >
                                {form.processing
                                    ? 'Submitting…'
                                    : 'Submit assessment'}
                            </button>
                        </div>
                    </form>
                ) : is_admin ? (
                    <section className="mt-6 space-y-4">
                        {assessment.questions.map((question, index) => (
                            <article
                                key={question.id}
                                className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                            >
                                <h2 className="font-semibold text-foreground">
                                    {index + 1}. {question.question}
                                </h2>
                                <ul className="mt-3 space-y-2 text-sm text-muted-foreground">
                                    {question.options.map((option) => (
                                        <li key={option.key}>{option.text}</li>
                                    ))}
                                </ul>
                            </article>
                        ))}
                    </section>
                ) : (
                    <div className="mt-6 rounded-2xl border border-border bg-card p-6">
                        <Link
                            href={`/courses/${course.slug}/assessments`}
                            className="text-sm font-semibold text-primary hover:text-primary"
                        >
                            Return to course assessments
                        </Link>
                    </div>
                )}
            </main>
        </>
    );
}
