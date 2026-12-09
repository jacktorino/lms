import { Head, Link } from '@inertiajs/react';
import {
    BookOpen,
    BookOpenCheck,
    ArrowRight,
    LayoutGrid,
    List,
    Mail,
    Megaphone,
    Search,
    Sparkles,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { CourseCard } from '@/components/learning/course-card';
import type { Course, LearningModule } from '@/types/lms';

type Props = {
    modules: LearningModule[];
    courses: Course[];
    auth: { user: { name: string } | null };
};

function formatDayAndDate(date = new Date()): string {
    return new Intl.DateTimeFormat('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(date);
    // Example output: "Tuesday, December 8, 2026"
}

function getTimeGreeting(date = new Date()): string {
    const hour = date.getHours();

    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
}

export default function LearningHome({ modules, courses, auth }: Props) {
    const [search, setSearch] = useState('');
    const [layout, setLayout] = useState<'list' | 'grid'>('list');
    const query = search.trim().toLowerCase();
    const greeting = getTimeGreeting();
    const formattedDate = formatDayAndDate();
    const filteredCourses = useMemo(
        () =>
            courses.filter((course) =>
                `${course.title} ${course.summary} ${course.module?.title ?? ''} ${course.instructor}`
                    .toLowerCase()
                    .includes(query),
            ),
        [courses, query],
    );
    const groups = [
        ...modules
            .map((module) => ({
                key: module.slug,
                title: module.title,
                courses: filteredCourses.filter(
                    (course) => course.module?.slug === module.slug,
                ),
            }))
            .filter((group) => group.courses.length > 0),
        {
            key: 'other',
            title: 'Other courses',
            courses: filteredCourses.filter((course) => !course.module),
        },
    ].filter((group) => group.courses.length > 0);
    const inProgress = courses.filter(
        (course) => course.progress > 0 && course.progress < 100,
    );
    const completed = courses.filter(
        (course) => course.progress === 100,
    ).length;
    const firstName = auth.user?.name.split(' ')[0];

    return (
        <>
            <Head title="Courses" />
            <div className="p-3">
                <header className="">
                    <div className="relative max-w-2xl p-2">
                        <h1 className="text-dark text-4xl font-semibold">
                            {firstName
                                ? `${greeting}, ${firstName}`
                                : `${greeting} · University of the Visayas Lifelong Learning`}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {formattedDate}
                        </p>
                        {auth.user && (
                            <div className="mt-4 flex flex-wrap gap-2">
                                <Link
                                    href="/announcements"
                                    className="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-card px-3 text-sm font-medium text-foreground shadow-sm hover:border-primary/30 hover:bg-accent hover:text-primary"
                                >
                                    <Megaphone className="size-4" />
                                    Announcements
                                </Link>
                                <Link
                                    href="/messages"
                                    className="inline-flex h-9 items-center gap-2 rounded-xl border border-border bg-card px-3 text-sm font-medium text-foreground shadow-sm hover:border-primary/30 hover:bg-accent hover:text-primary"
                                >
                                    <Mail className="size-4" />
                                    Messages
                                </Link>
                            </div>
                        )}
                    </div>
                </header>

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_260px]">
                    <section className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2 border-b border-border pb-4">
                            <div
                                role="group"
                                aria-label="Course layout"
                                className="flex rounded-xl border border-border bg-card p-1 shadow-sm"
                            >
                                <button
                                    type="button"
                                    aria-label="List view"
                                    aria-pressed={layout === 'list'}
                                    onClick={() => setLayout('list')}
                                    className={`flex size-8 items-center justify-center rounded-lg ${layout === 'list' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-muted'}`}
                                >
                                    <List className="size-4" />
                                </button>
                                <button
                                    type="button"
                                    aria-label="Grid view"
                                    aria-pressed={layout === 'grid'}
                                    onClick={() => setLayout('grid')}
                                    className={`flex size-8 items-center justify-center rounded-lg ${layout === 'grid' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:bg-muted'}`}
                                >
                                    <LayoutGrid className="size-4" />
                                </button>
                            </div>
                            <label className="flex h-11 min-w-52 flex-1 items-center gap-2 rounded-xl border border-border bg-card px-3.5 text-muted-foreground shadow-sm sm:max-w-sm">
                                <Search className="size-4 shrink-0" />
                                <span className="sr-only">Search courses</span>
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Find your next course"
                                    className="w-full border-0 bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground focus:ring-0"
                                />
                            </label>
                            <span className="rounded-full bg-accent px-3 py-1.5 text-xs font-medium text-primary">
                                {filteredCourses.length}{' '}
                                {filteredCourses.length === 1
                                    ? 'result'
                                    : 'results'}
                            </span>
                        </div>

                        {groups.length > 0 ? (
                            groups.map((group) => (
                                <section key={group.key} className="mt-4">
                                    <h2 className="mb-3 text-sm font-semibold text-foreground">
                                        {group.title}
                                    </h2>
                                    <div
                                        className={
                                            layout === 'list'
                                                ? 'space-y-3'
                                                : 'grid gap-4 sm:grid-cols-2 2xl:grid-cols-3'
                                        }
                                    >
                                        {group.courses.map((course) => (
                                            <CourseCard
                                                key={course.id}
                                                course={course}
                                                layout={layout}
                                            />
                                        ))}
                                    </div>
                                </section>
                            ))
                        ) : (
                            <div className="mt-4 border border-dashed border-border bg-card p-10 text-center">
                                <Search className="mx-auto size-7 text-muted-foreground" />
                                <h2 className="mt-3 font-semibold text-foreground">
                                    No courses found
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Try another search or explore the course
                                    catalog.
                                </p>
                                <Link
                                    href="/courses"
                                    className="mt-4 inline-flex text-sm font-semibold text-primary hover:text-primary"
                                >
                                    Browse all courses
                                </Link>
                            </div>
                        )}
                    </section>

                    <aside className="space-y-4">
                        <section className="rounded-2xl border border-border/90 bg-card shadow-sm">
                            <h2 className="border-b border-border px-5 py-4 text-sm font-semibold text-foreground">
                                {auth.user
                                    ? 'Learning overview'
                                    : 'Get started'}
                            </h2>
                            {auth.user ? (
                                <div className="space-y-4 p-5">
                                    <OverviewRow
                                        icon={BookOpen}
                                        label="Course library"
                                        value={courses.length}
                                    />
                                    <OverviewRow
                                        icon={BookOpenCheck}
                                        label="In progress"
                                        value={inProgress.length}
                                    />
                                    <OverviewRow
                                        icon={BookOpenCheck}
                                        label="Completed"
                                        value={completed}
                                    />
                                    <Link
                                        href="/progress"
                                        className="group flex items-center justify-between border-t border-border pt-4 text-sm font-medium text-primary hover:text-primary"
                                    >
                                        View my progress{' '}
                                        <ArrowRight className="size-4 transition group-hover:translate-x-1" />
                                    </Link>
                                </div>
                            ) : (
                                <div className="p-4">
                                    <p className="text-sm leading-6 text-muted-foreground">
                                        Sign in to open your courses and save
                                        learning progress.
                                    </p>
                                    <Link
                                        href="/login"
                                        className="mt-3 inline-flex h-9 items-center rounded-md bg-primary px-3 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                                    >
                                        Sign in
                                    </Link>
                                </div>
                            )}
                        </section>

                        <section className="border border-border bg-card">
                            <div className="flex items-center justify-between border-b border-border px-4 py-3">
                                <h2 className="text-sm font-semibold text-foreground">
                                    Learning modules
                                </h2>
                                <Link
                                    href="/modules"
                                    className="text-xs font-medium text-primary hover:text-primary"
                                >
                                    All
                                </Link>
                            </div>
                            <div className="divide-y divide-border">
                                {modules.map((module) => (
                                    <Link
                                        key={module.id}
                                        href={`/modules/${module.slug}`}
                                        className="block px-4 py-3 text-sm text-foreground transition hover:bg-accent hover:text-primary"
                                    >
                                        <span className="block font-medium">
                                            {module.title}
                                        </span>
                                        <span className="mt-1 block text-xs text-muted-foreground">
                                            {module.course_count} courses
                                        </span>
                                    </Link>
                                ))}
                                {!modules.length && (
                                    <p className="px-4 py-3 text-sm text-muted-foreground">
                                        Modules will appear here.
                                    </p>
                                )}
                            </div>
                        </section>
                    </aside>
                </div>
            </div>
        </>
    );
}

function OverviewRow({
    icon: Icon,
    label,
    value,
}: {
    icon: typeof BookOpen;
    label: string;
    value: number;
}) {
    return (
        <div className="flex items-center gap-3">
            <span className="flex size-9 items-center justify-center bg-accent text-primary">
                <Icon className="size-4" />
            </span>
            <span className="min-w-0 flex-1 text-sm text-muted-foreground">
                {label}
            </span>
            <span className="font-semibold text-foreground tabular-nums">
                {value}
            </span>
        </div>
    );
}
