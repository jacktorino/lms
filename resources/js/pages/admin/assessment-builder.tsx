import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';

type SectionOption = { id: number; title: string };
type QuestionData = {
    question: string;
    options: string[];
    answer_index: number;
    points: number;
};
type Props = {
    course: { title: string; slug: string };
    sections: SectionOption[];
    selected_section_id: number | null;
};

const fieldClass =
    'mt-1.5 h-11 w-full rounded-xl border border-border bg-card px-3.5 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/10';
const areaClass =
    'mt-1.5 min-h-24 w-full rounded-xl border border-border bg-card px-3.5 py-3 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/10';

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p className="mt-1 text-xs font-medium text-destructive">{message}</p>
    ) : null;
}

export default function AssessmentBuilder({
    course,
    sections,
    selected_section_id,
}: Props) {
    const form = useForm({
        course_section_id: selected_section_id ?? '',
        title: '',
        description: '',
        pass_pct: 60,
        max_attempts: 0,
        show_answers: true,
        due_at: '',
        block_late: false,
        pool_size: 0,
        certificate_enabled: true,
        shuffle_questions: true,
        shuffle_answers: true,
        questions: [
            {
                question: '',
                options: ['', ''],
                answer_index: 0,
                points: 1,
            },
        ] satisfies QuestionData[],
    });
    const errors = form.errors as Record<string, string | undefined>;

    function updateQuestion(
        index: number,
        changes: Partial<QuestionData>,
    ): void {
        form.setData(
            'questions',
            form.data.questions.map((question, questionIndex) =>
                questionIndex === index
                    ? { ...question, ...changes }
                    : question,
            ),
        );
    }

    function updateOption(
        questionIndex: number,
        optionIndex: number,
        value: string,
    ): void {
        const question = form.data.questions[questionIndex];
        updateQuestion(questionIndex, {
            options: question.options.map((option, index) =>
                index === optionIndex ? value : option,
            ),
        });
    }

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post(`/courses/${course.slug}/assessments`);
    }

    return (
        <>
            <Head title="Create assessment" />
            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href={`/courses/${course.slug}`}
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to course
                </Link>
                <header className="mt-5 rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 p-6 text-primary-foreground sm:p-8">
                    <p className="text-sm font-medium text-primary-foreground/80">
                        {course.title}
                    </p>
                    <h1 className="mt-2 text-3xl font-semibold tracking-tight">
                        Create assessment
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-6 text-primary-foreground/80">
                        Build a multiple-choice assessment. Correct answers stay
                        private and are checked on the server.
                    </p>
                </header>

                <form onSubmit={submit} className="mt-6 space-y-5">
                    <section className="grid gap-4 rounded-2xl border border-border bg-card p-5 shadow-sm sm:grid-cols-2 sm:p-6">
                        <label className="text-sm font-medium text-foreground">
                            Module
                            <select
                                required
                                value={form.data.course_section_id}
                                onChange={(event) =>
                                    form.setData(
                                        'course_section_id',
                                        Number(event.target.value),
                                    )
                                }
                                className={fieldClass}
                            >
                                {sections.map((section) => (
                                    <option key={section.id} value={section.id}>
                                        {section.title}
                                    </option>
                                ))}
                            </select>
                            <FieldError message={errors.course_section_id} />
                        </label>
                        <label className="text-sm font-medium text-foreground">
                            Assessment title
                            <input
                                required
                                maxLength={190}
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                className={fieldClass}
                            />
                            <FieldError message={errors.title} />
                        </label>
                        <label className="text-sm font-medium text-foreground sm:col-span-2">
                            Description
                            <textarea
                                maxLength={5000}
                                value={form.data.description}
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                className={areaClass}
                            />
                            <FieldError message={errors.description} />
                        </label>
                        <label className="text-sm font-medium text-foreground">
                            Passing score (%)
                            <input
                                type="number"
                                min={0}
                                max={100}
                                required
                                value={form.data.pass_pct}
                                onChange={(event) =>
                                    form.setData(
                                        'pass_pct',
                                        Number(event.target.value),
                                    )
                                }
                                className={fieldClass}
                            />
                            <FieldError message={errors.pass_pct} />
                        </label>
                        <label className="text-sm font-medium text-foreground">
                            Maximum attempts (0 = unlimited)
                            <input
                                type="number"
                                min={0}
                                max={1000}
                                required
                                value={form.data.max_attempts}
                                onChange={(event) =>
                                    form.setData(
                                        'max_attempts',
                                        Number(event.target.value),
                                    )
                                }
                                className={fieldClass}
                            />
                            <FieldError message={errors.max_attempts} />
                        </label>
                        <label className="text-sm font-medium text-foreground">
                            Deadline (optional)
                            <input
                                type="datetime-local"
                                value={form.data.due_at}
                                onChange={(event) =>
                                    form.setData('due_at', event.target.value)
                                }
                                className={fieldClass}
                            />
                            <FieldError message={errors.due_at} />
                        </label>
                        <label className="text-sm font-medium text-foreground">
                            Question pool (0 = all questions)
                            <input
                                type="number"
                                min={0}
                                max={500}
                                required
                                value={form.data.pool_size}
                                onChange={(event) =>
                                    form.setData(
                                        'pool_size',
                                        Number(event.target.value),
                                    )
                                }
                                className={fieldClass}
                            />
                            <FieldError message={errors.pool_size} />
                        </label>
                        <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
                            {(
                                [
                                    [
                                        'show_answers',
                                        'Show correct answers after submission',
                                    ],
                                    [
                                        'block_late',
                                        'Block submissions after the deadline',
                                    ],
                                    [
                                        'certificate_enabled',
                                        'Issue a certificate on passing',
                                    ],
                                    [
                                        'shuffle_questions',
                                        'Shuffle question order',
                                    ],
                                    ['shuffle_answers', 'Shuffle answer order'],
                                ] as const
                            ).map(([key, label]) => (
                                <label
                                    key={key}
                                    className="flex items-start gap-2.5 text-sm text-foreground"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data[key]}
                                        onChange={(event) =>
                                            form.setData(
                                                key,
                                                event.target.checked,
                                            )
                                        }
                                        className="mt-0.5 size-4 rounded border-border accent-emerald-800"
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>
                    </section>

                    <section className="space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    Questions
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Add between 2 and 6 options per question.
                                </p>
                                <FieldError message={errors.questions} />
                            </div>
                            <button
                                type="button"
                                onClick={() =>
                                    form.setData('questions', [
                                        ...form.data.questions,
                                        {
                                            question: '',
                                            options: ['', ''],
                                            answer_index: 0,
                                            points: 1,
                                        },
                                    ])
                                }
                                disabled={form.data.questions.length >= 100}
                                className="inline-flex h-10 items-center gap-2 rounded-xl border border-primary px-4 text-sm font-semibold text-primary hover:bg-accent disabled:opacity-50"
                            >
                                <Plus className="size-4" />
                                Add question
                            </button>
                        </div>
                        {form.data.questions.map((question, questionIndex) => (
                            <article
                                key={questionIndex}
                                className="space-y-4 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <h3 className="font-semibold text-foreground">
                                        Question {questionIndex + 1}
                                    </h3>
                                    {form.data.questions.length > 1 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                form.setData(
                                                    'questions',
                                                    form.data.questions.filter(
                                                        (_, index) =>
                                                            index !==
                                                            questionIndex,
                                                    ),
                                                )
                                            }
                                            className="inline-flex size-9 items-center justify-center rounded-lg text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                            aria-label={`Remove question ${questionIndex + 1}`}
                                        >
                                            <Trash2 className="size-4" />
                                        </button>
                                    )}
                                </div>
                                <label className="block text-sm font-medium text-foreground">
                                    Question text
                                    <textarea
                                        required
                                        maxLength={2000}
                                        value={question.question}
                                        onChange={(event) =>
                                            updateQuestion(questionIndex, {
                                                question: event.target.value,
                                            })
                                        }
                                        className={areaClass}
                                    />
                                    <FieldError
                                        message={
                                            errors[
                                                `questions.${questionIndex}.question`
                                            ]
                                        }
                                    />
                                </label>
                                <div className="space-y-2">
                                    <p className="text-sm font-medium text-foreground">
                                        Answer options
                                    </p>
                                    {question.options.map(
                                        (option, optionIndex) => (
                                            <div
                                                key={optionIndex}
                                                className="flex items-center gap-2"
                                            >
                                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-xs font-semibold text-muted-foreground">
                                                    {String.fromCharCode(
                                                        65 + optionIndex,
                                                    )}
                                                </span>
                                                <input
                                                    required
                                                    maxLength={500}
                                                    value={option}
                                                    onChange={(event) =>
                                                        updateOption(
                                                            questionIndex,
                                                            optionIndex,
                                                            event.target.value,
                                                        )
                                                    }
                                                    aria-label={`Question ${questionIndex + 1} option ${optionIndex + 1}`}
                                                    className="h-10 min-w-0 flex-1 rounded-xl border border-border px-3 text-sm outline-none focus:border-primary focus:ring-2 focus:ring-primary/10"
                                                />
                                                {question.options.length >
                                                    2 && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            updateQuestion(
                                                                questionIndex,
                                                                {
                                                                    options:
                                                                        question.options.filter(
                                                                            (
                                                                                _,
                                                                                index,
                                                                            ) =>
                                                                                index !==
                                                                                optionIndex,
                                                                        ),
                                                                    answer_index:
                                                                        question.answer_index >
                                                                        optionIndex
                                                                            ? question.answer_index -
                                                                              1
                                                                            : Math.min(
                                                                                  question.answer_index,
                                                                                  question
                                                                                      .options
                                                                                      .length -
                                                                                      2,
                                                                              ),
                                                                },
                                                            )
                                                        }
                                                        aria-label={`Remove option ${optionIndex + 1}`}
                                                        className="flex size-9 shrink-0 items-center justify-center rounded-lg text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                )}
                                            </div>
                                        ),
                                    )}
                                    <FieldError
                                        message={
                                            errors[
                                                `questions.${questionIndex}.options`
                                            ]
                                        }
                                    />
                                    {question.options.length < 6 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                updateQuestion(questionIndex, {
                                                    options: [
                                                        ...question.options,
                                                        '',
                                                    ],
                                                })
                                            }
                                            className="mt-1 inline-flex items-center gap-1 text-sm font-medium text-primary hover:text-primary"
                                        >
                                            <Plus className="size-4" />
                                            Add option
                                        </button>
                                    )}
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label className="text-sm font-medium text-foreground">
                                        Correct option
                                        <select
                                            value={question.answer_index}
                                            onChange={(event) =>
                                                updateQuestion(questionIndex, {
                                                    answer_index: Number(
                                                        event.target.value,
                                                    ),
                                                })
                                            }
                                            className={fieldClass}
                                        >
                                            {question.options.map(
                                                (_, index) => (
                                                    <option
                                                        key={index}
                                                        value={index}
                                                    >
                                                        Option{' '}
                                                        {String.fromCharCode(
                                                            65 + index,
                                                        )}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <FieldError
                                            message={
                                                errors[
                                                    `questions.${questionIndex}.answer_index`
                                                ]
                                            }
                                        />
                                    </label>
                                    <label className="text-sm font-medium text-foreground">
                                        Points
                                        <input
                                            type="number"
                                            min={1}
                                            max={1000}
                                            required
                                            value={question.points}
                                            onChange={(event) =>
                                                updateQuestion(questionIndex, {
                                                    points: Number(
                                                        event.target.value,
                                                    ),
                                                })
                                            }
                                            className={fieldClass}
                                        />
                                        <FieldError
                                            message={
                                                errors[
                                                    `questions.${questionIndex}.points`
                                                ]
                                            }
                                        />
                                    </label>
                                </div>
                            </article>
                        ))}
                    </section>

                    <div className="flex flex-wrap justify-end gap-3">
                        <Link
                            href={`/courses/${course.slug}`}
                            className="inline-flex h-11 items-center justify-center rounded-xl border border-border px-5 text-sm font-semibold text-foreground hover:bg-background"
                        >
                            Cancel
                        </Link>
                        <button
                            type="submit"
                            disabled={form.processing || sections.length === 0}
                            className="inline-flex h-11 items-center justify-center rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {form.processing
                                ? 'Creating…'
                                : 'Create assessment'}
                        </button>
                    </div>
                </form>
            </main>
        </>
    );
}
