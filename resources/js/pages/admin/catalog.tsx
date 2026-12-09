import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowUpRight,
    BookOpen,
    BookPlus,
    CheckCircle2,
    Clock3,
    GraduationCap,
    Plus,
    Search,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';

type CourseOption = {
    id: number;
    title: string;
    slug: string;
    summary: string;
    module: string | null;
    lesson_count: number;
    level: string;
    duration_minutes: number;
    banner_url: string | null;
    enrollment_count: number;
    url: string;
    status: string;
};

type Props = { courses: CourseOption[] };

const fieldClass =
    'mt-1.5 h-11 w-full rounded-xl border border-border bg-card px-3.5 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/10';
const textAreaClass =
    'mt-1.5 min-h-28 w-full rounded-xl border border-border bg-card px-3.5 py-3 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/10';

function FieldError({ message }: { message?: string }) {
    return message ? (
        <p className="mt-1.5 text-xs font-medium text-destructive">{message}</p>
    ) : null;
}

export default function CatalogManagement({ courses }: Props) {
    const [showCreateForm, setShowCreateForm] = useState(false);
    const [search, setSearch] = useState('');
    const form = useForm({
        title: '',
        summary: '',
        level: 'Beginner',
        banner: null as File | null,
    });

    function createCourse(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/admin/courses', {
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                setShowCreateForm(false);
            },
        });
    }

    const normalizedSearch = search.trim().toLowerCase();
    const visibleCourses = courses.filter((course) =>
        [
            course.title,
            course.summary,
            course.module ?? '',
            course.level,
            course.status,
        ]
            .join(' ')
            .toLowerCase()
            .includes(normalizedSearch),
    );
    const totalLessons = courses.reduce(
        (total, course) => total + course.lesson_count,
        0,
    );
    const totalEnrollments = courses.reduce(
        (total, course) => total + course.enrollment_count,
        0,
    );
    const openCourses = courses.filter(
        (course) => course.status === 'open',
    ).length;

    return (
        <>
            <Head title="Manage courses" />
            <main className="mx-auto max-w-[1440px] px-4 py-8 sm:px-7 lg:px-10">
                <header className="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 px-6 py-7 text-primary-foreground shadow-sm sm:px-9 sm:py-9">
                    <div
                        aria-hidden="true"
                        className="absolute -top-32 -right-4 size-80 rounded-full border-[48px] border-primary-foreground/[0.045]"
                    />
                    <div className="relative flex flex-wrap items-start justify-between gap-5">
                        <div>
                            <span className="inline-flex items-center gap-2 rounded-full bg-primary-foreground/10 px-3 py-1.5 text-xs font-semibold text-primary-foreground/85">
                                <CheckCircle2 className="size-3.5" />
                                Administrator workspace
                            </span>
                            <h1 className="mt-4 text-3xl font-semibold tracking-tight sm:text-4xl">
                                Manage your courses
                            </h1>
                            <p className="mt-2 max-w-2xl text-sm leading-6 text-primary-foreground/80">
                                Create courses, organize learning content, and
                                control access from one place.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowCreateForm((open) => !open)}
                            aria-expanded={showCreateForm}
                            aria-controls="create-course"
                            className="inline-flex h-10 items-center gap-2 rounded-xl bg-card px-4 text-sm font-semibold text-primary shadow-sm transition hover:bg-accent"
                        >
                            {showCreateForm ? (
                                <X className="size-4" />
                            ) : (
                                <Plus className="size-4" />
                            )}
                            {showCreateForm ? 'Close form' : 'Create a course'}
                        </button>
                    </div>
                </header>

                <section
                    aria-label="Course overview"
                    className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                >
                    {[
                        {
                            label: 'Total courses',
                            value: courses.length,
                            icon: BookOpen,
                            tone: 'text-primary bg-accent',
                        },
                        {
                            label: 'Open courses',
                            value: openCourses,
                            icon: CheckCircle2,
                            tone: 'text-success bg-success/10',
                        },
                        {
                            label: 'Learner enrollments',
                            value: totalEnrollments,
                            icon: Users,
                            tone: 'text-info bg-info/10',
                        },
                        {
                            label: 'Lessons',
                            value: totalLessons,
                            icon: Clock3,
                            tone: 'text-warning bg-warning/10',
                        },
                    ].map(({ label, value, icon: Icon, tone }) => (
                        <article
                            key={label}
                            className="flex items-center gap-3 rounded-2xl border border-border bg-card px-4 py-3 shadow-sm shadow-foreground/[0.02]"
                        >
                            <span
                                className={`flex size-10 items-center justify-center rounded-xl ${tone}`}
                            >
                                <Icon className="size-5" />
                            </span>
                            <span>
                                <span className="block text-xs font-medium text-muted-foreground">
                                    {label}
                                </span>
                                <span className="mt-0.5 block text-xl font-semibold text-foreground">
                                    {value}
                                </span>
                            </span>
                        </article>
                    ))}
                </section>

                {showCreateForm && (
                    <section
                        id="create-course"
                        className="mt-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-7"
                    >
                        <div className="flex items-start gap-3">
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                                <BookPlus className="size-5" />
                            </span>
                            <div>
                                <h2 className="text-lg font-semibold text-foreground">
                                    Create a course
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Add the course details first. You can build
                                    its modules, lessons, resources, and
                                    assessments next.
                                </p>
                            </div>
                        </div>

                        <form
                            onSubmit={createCourse}
                            className="mt-6 grid gap-4 lg:grid-cols-2"
                        >
                            <label className="block text-sm font-medium text-foreground">
                                Course name
                                <input
                                    required
                                    maxLength={150}
                                    value={form.data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="e.g. Digital skills for work"
                                    className={fieldClass}
                                />
                                <FieldError message={form.errors.title} />
                            </label>
                            <label className="block text-sm font-medium text-foreground">
                                Course level
                                <select
                                    value={form.data.level}
                                    onChange={(event) =>
                                        form.setData(
                                            'level',
                                            event.target.value,
                                        )
                                    }
                                    className={fieldClass}
                                >
                                    <option>Beginner</option>
                                    <option>Intermediate</option>
                                    <option>Advanced</option>
                                    <option>All levels</option>
                                </select>
                            </label>
                            <label className="block text-sm font-medium text-foreground lg:col-span-2">
                                Course description
                                <textarea
                                    required
                                    maxLength={2000}
                                    value={form.data.summary}
                                    onChange={(event) =>
                                        form.setData(
                                            'summary',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="What will learners learn in this course?"
                                    className={textAreaClass}
                                />
                                <FieldError message={form.errors.summary} />
                            </label>
                            <label className="block text-sm font-medium text-foreground lg:col-span-2">
                                Course banner (optional)
                                <input
                                    type="file"
                                    accept="image/*"
                                    onChange={(event) =>
                                        form.setData(
                                            'banner',
                                            event.target.files?.[0] ?? null,
                                        )
                                    }
                                    className={`${fieldClass} py-2`}
                                />
                                <FieldError message={form.errors.banner} />
                            </label>
                            <div className="flex flex-wrap gap-2 border-t border-border pt-4 lg:col-span-2">
                                <button
                                    type="button"
                                    onClick={() => setShowCreateForm(false)}
                                    className="inline-flex h-10 items-center justify-center rounded-xl border border-border px-4 text-sm font-semibold text-foreground transition hover:bg-muted"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground transition hover:bg-primary/90 disabled:opacity-60"
                                >
                                    <Plus className="size-4" />
                                    {form.processing
                                        ? 'Creating…'
                                        : 'Create course'}
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                <section className="mt-5 rounded-2xl border border-border bg-card p-5 shadow-sm shadow-foreground/[0.02] sm:p-7">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <p className="text-xs font-semibold tracking-[0.15em] text-primary uppercase">
                                Learning catalog
                            </p>
                            <h2 className="mt-1 text-xl font-semibold text-foreground">
                                Choose a course to work on
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Open a course workspace to manage modules and
                                learning content.
                            </p>
                        </div>
                        <label className="relative block w-full sm:max-w-xs">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search courses"
                                aria-label="Search courses"
                                className="h-10 w-full rounded-xl border border-border bg-background pr-3 pl-9 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/10"
                            />
                        </label>
                    </div>

                    {visibleCourses.length > 0 ? (
                        <div className="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {visibleCourses.map((course) => (
                                <article
                                    key={course.id}
                                    className="group overflow-hidden rounded-2xl border border-border bg-background transition hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md"
                                >
                                    <Link
                                        href={course.url}
                                        aria-label={`Manage ${course.title}`}
                                        className="block focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                    >
                                        <div className="relative aspect-[16/8] overflow-hidden bg-gradient-to-br from-primary/20 via-accent to-muted">
                                            {course.banner_url ? (
                                                <img
                                                    src={course.banner_url}
                                                    alt=""
                                                    className="size-full object-cover transition group-hover:scale-[1.02]"
                                                />
                                            ) : (
                                                <div className="flex size-full items-center justify-center text-primary/70">
                                                    <GraduationCap className="size-12" />
                                                </div>
                                            )}
                                            <span
                                                className={`absolute top-3 left-3 rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${course.status === 'open' ? 'bg-success/10 text-success' : course.status === 'complete' ? 'bg-muted text-muted-foreground' : 'bg-warning/10 text-warning'}`}
                                            >
                                                {course.status}
                                            </span>
                                        </div>
                                        <div className="p-4">
                                            <div className="flex items-start justify-between gap-3">
                                                <div className="min-w-0">
                                                    <h3 className="line-clamp-2 font-semibold text-foreground transition group-hover:text-primary">
                                                        {course.title}
                                                    </h3>
                                                    <p className="mt-2 line-clamp-2 min-h-10 text-sm leading-5 text-muted-foreground">
                                                        {course.summary}
                                                    </p>
                                                </div>
                                                <ArrowUpRight className="mt-0.5 size-4 shrink-0 text-muted-foreground transition group-hover:text-primary" />
                                            </div>
                                            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border pt-3 text-xs text-muted-foreground">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <BookOpen className="size-3.5" />
                                                    {course.lesson_count}{' '}
                                                    {course.lesson_count === 1
                                                        ? 'lesson'
                                                        : 'lessons'}
                                                </span>
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Users className="size-3.5" />
                                                    {course.enrollment_count}{' '}
                                                    learners
                                                </span>
                                                <span>{course.level}</span>
                                            </div>
                                            <span className="mt-4 inline-flex h-9 w-full items-center justify-center gap-2 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground transition group-hover:bg-primary/90">
                                                Manage course content
                                                <ArrowUpRight className="size-4" />
                                            </span>
                                        </div>
                                    </Link>
                                </article>
                            ))}
                        </div>
                    ) : (
                        <div className="mt-5 rounded-xl border border-dashed border-border px-5 py-12 text-center">
                            <BookOpen className="mx-auto size-9 text-muted-foreground" />
                            <p className="mt-3 font-semibold text-foreground">
                                {courses.length
                                    ? 'No courses match your search'
                                    : 'No courses yet'}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {courses.length
                                    ? 'Try another title or keyword.'
                                    : 'Create your first course to start building an LMS.'}
                            </p>
                            {!courses.length && (
                                <button
                                    type="button"
                                    onClick={() => setShowCreateForm(true)}
                                    className="mt-4 inline-flex h-9 items-center gap-2 rounded-lg bg-primary px-3 text-sm font-semibold text-primary-foreground"
                                >
                                    <Plus className="size-4" />
                                    Create a course
                                </button>
                            )}
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
