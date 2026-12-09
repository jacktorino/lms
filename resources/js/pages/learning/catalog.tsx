import { Head, Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    BookOpenCheck,
    ChevronLeft,
    ChevronRight,
    Clock3,
    LayoutGrid,
    List,
    Search,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { CourseCard } from '@/components/learning/course-card';
import type { Course, LearningModule } from '@/types/lms';

type Props = {
    mode: 'modules' | 'courses';
    modules: LearningModule[];
    courses: Course[];
};
type CourseFilter = 'all' | 'open' | 'in-progress' | 'completed';

const colors: Record<string, string> = {
    blue: 'bg-chart-1/10 text-chart-1',
    orange: 'bg-chart-3/10 text-chart-3',
    green: 'bg-chart-2/10 text-chart-2',
    indigo: 'bg-chart-4/10 text-chart-4',
};

const selectClass =
    'h-10 min-w-36 rounded-md border border-border bg-card px-3 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/10';

export default function Catalog({ mode, modules, courses }: Props) {
    const { auth } = usePage<Props>().props;
    const [search, setSearch] = useState('');
    const [moduleFilter, setModuleFilter] = useState('all');
    const [courseFilter, setCourseFilter] = useState<CourseFilter>('all');
    const [layout, setLayout] = useState<'list' | 'grid'>('list');
    const [pageSize, setPageSize] = useState('25');
    const [page, setPage] = useState(1);
    const query = search.trim().toLowerCase();

    const filteredModules = useMemo(
        () =>
            modules.filter((module) =>
                `${module.title} ${module.description}`
                    .toLowerCase()
                    .includes(query),
            ),
        [modules, query],
    );
    const filteredCourses = useMemo(
        () =>
            courses.filter((course) => {
                const matchesQuery =
                    `${course.title} ${course.summary} ${course.module?.title ?? ''} ${course.instructor}`
                        .toLowerCase()
                        .includes(query);
                const matchesModule =
                    moduleFilter === 'all' ||
                    course.module?.slug === moduleFilter;
                const matchesStatus =
                    courseFilter === 'all' ||
                    (courseFilter === 'open' &&
                        course.effective_status !== 'closed') ||
                    (courseFilter === 'in-progress' &&
                        course.progress > 0 &&
                        course.progress < 100) ||
                    (courseFilter === 'completed' && course.progress === 100);

                return matchesQuery && matchesModule && matchesStatus;
            }),
        [courses, courseFilter, moduleFilter, query],
    );
    const pageLimit = Number(pageSize);
    const pageCount =
        pageLimit > 0
            ? Math.max(1, Math.ceil(filteredCourses.length / pageLimit))
            : 1;
    const firstItem = pageLimit > 0 ? (page - 1) * pageLimit : 0;
    const visibleCourses =
        pageLimit > 0
            ? filteredCourses.slice(firstItem, firstItem + pageLimit)
            : filteredCourses;
    const activeCourses = courses.filter(
        (course) => course.progress > 0 && course.progress < 100,
    ).length;
    const completedCourses = courses.filter(
        (course) => course.progress === 100,
    ).length;

    return (
        <>
            <Head title={mode === 'modules' ? 'Learning modules' : 'Courses'} />
            <div className="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
                <header className="mb-5">
                    <p className="text-xs font-semibold tracking-wide text-primary uppercase">
                        University of the Visayas · Lifelong Learning
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight text-foreground">
                        {mode === 'modules' ? 'Learning modules' : 'Courses'}
                    </h1>
                </header>

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_260px]">
                    <section className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2 border-b border-border pb-4">
                            {mode === 'courses' && (
                                <div
                                    role="group"
                                    aria-label="Course layout"
                                    className="flex rounded-md border border-border bg-card p-0.5"
                                >
                                    <button
                                        type="button"
                                        aria-label="List view"
                                        aria-pressed={layout === 'list'}
                                        onClick={() => setLayout('list')}
                                        className={`flex size-8 items-center justify-center rounded ${layout === 'list' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                                    >
                                        <List className="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        aria-label="Grid view"
                                        aria-pressed={layout === 'grid'}
                                        onClick={() => setLayout('grid')}
                                        className={`flex size-8 items-center justify-center rounded ${layout === 'grid' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted'}`}
                                    >
                                        <LayoutGrid className="size-4" />
                                    </button>
                                </div>
                            )}
                            <label className="flex h-10 min-w-52 flex-1 items-center gap-2 rounded-md border border-border bg-card px-3 text-muted-foreground sm:max-w-sm">
                                <Search className="size-4 shrink-0" />
                                <span className="sr-only">Search {mode}</span>
                                <input
                                    type="search"
                                    value={search}
                                    onChange={(event) => {
                                        setSearch(event.target.value);
                                        setPage(1);
                                    }}
                                    placeholder={`Search ${mode}`}
                                    className="w-full border-0 bg-transparent text-sm text-foreground outline-none placeholder:text-muted-foreground focus:ring-0"
                                />
                            </label>
                            {mode === 'courses' && (
                                <>
                                    <label
                                        className="sr-only"
                                        htmlFor="module-filter"
                                    >
                                        Filter by module
                                    </label>
                                    <select
                                        id="module-filter"
                                        value={moduleFilter}
                                        onChange={(event) => {
                                            setModuleFilter(event.target.value);
                                            setPage(1);
                                        }}
                                        className={selectClass}
                                    >
                                        <option value="all">All modules</option>
                                        {modules.map((module) => (
                                            <option
                                                key={module.id}
                                                value={module.slug}
                                            >
                                                {module.title}
                                            </option>
                                        ))}
                                    </select>
                                    <label
                                        className="sr-only"
                                        htmlFor="course-filter"
                                    >
                                        Filter courses
                                    </label>
                                    <select
                                        id="course-filter"
                                        value={courseFilter}
                                        onChange={(event) => {
                                            setCourseFilter(
                                                event.target
                                                    .value as CourseFilter,
                                            );
                                            setPage(1);
                                        }}
                                        className={selectClass}
                                    >
                                        <option value="all">All courses</option>
                                        <option value="open">
                                            Open courses
                                        </option>
                                        <option value="in-progress">
                                            In progress
                                        </option>
                                        <option value="completed">
                                            Completed
                                        </option>
                                    </select>
                                    <label
                                        className="sr-only"
                                        htmlFor="page-size"
                                    >
                                        Results per page
                                    </label>
                                    <select
                                        id="page-size"
                                        value={pageSize}
                                        onChange={(event) => {
                                            setPageSize(event.target.value);
                                            setPage(1);
                                        }}
                                        className="h-10 rounded-md border border-border bg-card px-2 text-sm text-foreground"
                                    >
                                        <option value="25">25</option>
                                        <option value="50">50</option>
                                        <option value="0">All</option>
                                    </select>
                                    <span className="text-xs text-muted-foreground">
                                        per page
                                    </span>
                                </>
                            )}
                        </div>

                        <p className="py-3 text-xs text-muted-foreground">
                            {mode === 'courses'
                                ? `${filteredCourses.length} ${filteredCourses.length === 1 ? 'result' : 'results'}`
                                : `${filteredModules.length} ${filteredModules.length === 1 ? 'module' : 'modules'}`}
                        </p>

                        {mode === 'modules' ? (
                            filteredModules.length > 0 ? (
                                <div className="space-y-3">
                                    {filteredModules.map((module, index) => (
                                        <Link
                                            key={module.id}
                                            href={`/modules/${module.slug}`}
                                            className="group flex items-center gap-4 border border-border bg-card p-4 transition hover:border-primary/30 hover:shadow-sm sm:p-5"
                                        >
                                            <span
                                                className={`flex size-11 shrink-0 items-center justify-center text-sm font-semibold ${colors[module.color] ?? colors.indigo}`}
                                            >
                                                {String(index + 1).padStart(
                                                    2,
                                                    '0',
                                                )}
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-semibold text-foreground group-hover:text-primary">
                                                    {module.title}
                                                </span>
                                                <span className="mt-1 line-clamp-2 block text-sm text-muted-foreground">
                                                    {module.description}
                                                </span>
                                            </span>
                                            <span className="hidden items-center gap-4 text-xs text-muted-foreground sm:flex">
                                                <span>
                                                    {module.course_count}{' '}
                                                    courses
                                                </span>
                                                <span>
                                                    {module.lesson_count}{' '}
                                                    lessons
                                                </span>
                                            </span>
                                        </Link>
                                    ))}
                                </div>
                            ) : (
                                <EmptyState text="No modules matched your search." />
                            )
                        ) : visibleCourses.length > 0 ? (
                            <div
                                className={
                                    layout === 'list'
                                        ? 'space-y-3'
                                        : 'grid gap-4 sm:grid-cols-2 2xl:grid-cols-3'
                                }
                            >
                                {visibleCourses.map((course) => (
                                    <CourseCard
                                        key={course.id}
                                        course={course}
                                        layout={layout}
                                    />
                                ))}
                            </div>
                        ) : (
                            <EmptyState text="No courses matched your filters." />
                        )}
                        {mode === 'courses' &&
                            pageLimit > 0 &&
                            filteredCourses.length > pageLimit && (
                                <nav
                                    aria-label="Course results pages"
                                    className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"
                                >
                                    <p className="text-xs text-muted-foreground">
                                        Showing {firstItem + 1}–
                                        {Math.min(
                                            firstItem + pageLimit,
                                            filteredCourses.length,
                                        )}{' '}
                                        of {filteredCourses.length}
                                    </p>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            disabled={page === 1}
                                            onClick={() =>
                                                setPage((current) =>
                                                    Math.max(1, current - 1),
                                                )
                                            }
                                            className="inline-flex h-9 items-center gap-1 border border-border bg-card px-3 text-sm text-foreground hover:bg-background disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <ChevronLeft className="size-4" />
                                            Previous
                                        </button>
                                        <span className="text-xs text-muted-foreground">
                                            Page {page} of {pageCount}
                                        </span>
                                        <button
                                            type="button"
                                            disabled={page >= pageCount}
                                            onClick={() =>
                                                setPage((current) =>
                                                    Math.min(
                                                        pageCount,
                                                        current + 1,
                                                    ),
                                                )
                                            }
                                            className="inline-flex h-9 items-center gap-1 border border-border bg-card px-3 text-sm text-foreground hover:bg-background disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            Next
                                            <ChevronRight className="size-4" />
                                        </button>
                                    </div>
                                </nav>
                            )}
                    </section>

                    <aside className="space-y-4">
                        <section className="border border-border bg-card">
                            <h2 className="border-b border-border px-4 py-3 text-sm font-semibold text-foreground">
                                Learning overview
                            </h2>
                            <div className="space-y-4 p-4">
                                <OverviewItem
                                    icon={BookOpen}
                                    label="Available courses"
                                    value={courses.length}
                                />
                                <OverviewItem
                                    icon={BookOpenCheck}
                                    label="In progress"
                                    value={activeCourses}
                                />
                                <OverviewItem
                                    icon={Clock3}
                                    label="Completed"
                                    value={completedCourses}
                                />
                                {auth.user && (
                                    <Link
                                        href="/progress"
                                        className="block border-t border-border pt-3 text-sm font-medium text-primary hover:text-primary"
                                    >
                                        View my progress
                                    </Link>
                                )}
                            </div>
                        </section>
                        <section className="border border-border bg-card">
                            <h2 className="border-b border-border px-4 py-3 text-sm font-semibold text-foreground">
                                Learning modules
                            </h2>
                            <div className="divide-y divide-border">
                                {modules.map((module) => (
                                    <Link
                                        key={module.id}
                                        href={`/modules/${module.slug}`}
                                        className="block px-4 py-3 text-sm text-foreground transition hover:bg-accent hover:text-primary"
                                    >
                                        {module.title}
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

function OverviewItem({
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

function EmptyState({ text }: { text: string }) {
    return (
        <p className="border border-dashed border-border bg-card p-8 text-center text-sm text-muted-foreground">
            {text}
        </p>
    );
}
