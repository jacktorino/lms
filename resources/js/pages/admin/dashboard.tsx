import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BookOpen,
    ClipboardList,
    FilePlus2,
    GraduationCap,
    Plus,
    UsersRound,
} from 'lucide-react';

type Props = {
    stats: {
        users: number;
        students: number;
        courses: number;
        modules: number;
        lessons: number;
        enrollments: number;
    };
    recentEnrollments: {
        id: number;
        student: string;
        email: string;
        course: string;
        course_url: string;
        enrolled_at: string;
    }[];
    courses: {
        id: number;
        title: string;
        slug: string;
        summary: string;
        level: string;
        banner_url: string | null;
    }[];
    auth: { user: { name: string } };
};

function formatDayAndDate(date = new Date()): string {
    return new Intl.DateTimeFormat('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(date);
}

function getTimeGreeting(date = new Date()): string {
    const hour = date.getHours();

    if (hour < 12) return 'Good morning';
    if (hour < 18) return 'Good afternoon';
    return 'Good evening';
}

export default function AdminDashboard({
    stats,
    recentEnrollments,
    courses,
    auth,
}: Props) {
    const firstName = auth.user.name.split(' ')[0];
    const greeting = getTimeGreeting();
    const formattedDate = formatDayAndDate();

    return (
        <>
            <Head title="Admin dashboard" />
            <div className="space-y-5 p-4 sm:p-5">
                <header className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                    <div className="min-w-0">
                        <p className="text-xs font-semibold tracking-[0.16em] text-primary uppercase">
                            University of the Visayas · Lifelong Learning
                        </p>
                        <h1 className="mt-2 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            {firstName ? `${greeting}, ${firstName}` : greeting}
                        </h1>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {formattedDate}
                            <span className="mx-2 text-muted-foreground">
                                ·
                            </span>
                            A snapshot of your learning community
                        </p>
                    </div>
                    <div className="flex shrink-0 flex-wrap gap-2">
                        <Link
                            href="/admin/catalog"
                            className="inline-flex h-10 items-center gap-2 rounded-full border border-border bg-card px-4 text-sm font-medium text-foreground shadow-sm transition hover:border-primary/30 hover:text-primary"
                        >
                            <BookOpen className="size-4" />
                            Course catalog
                        </Link>
                        <Link
                            href="/admin/enrollments"
                            className="inline-flex h-10 items-center gap-2 rounded-full bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm transition hover:bg-primary/90"
                        >
                            <Plus className="size-4" />
                            Assign learners
                        </Link>
                    </div>
                </header>

                <section
                    aria-label="Platform overview"
                    className="grid gap-4 xl:grid-cols-12"
                >
                    <article className="flex min-h-[19rem] flex-col rounded-3xl border border-border/80 bg-card p-5 shadow-sm shadow-foreground/[0.03] sm:p-6 xl:col-span-6">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Learning platform
                                </p>
                                <h2 className="mt-1 text-lg font-semibold text-foreground">
                                    Course catalog
                                </h2>
                            </div>
                            <Link
                                href="/admin/catalog"
                                aria-label="Open course catalog"
                                className="flex size-9 shrink-0 items-center justify-center rounded-full border border-border text-muted-foreground transition hover:border-primary/30 hover:text-primary"
                            >
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                        <div className="mt-5 flex items-end gap-3">
                            <span className="text-5xl font-semibold tracking-tight text-foreground">
                                {stats.courses.toLocaleString()}
                            </span>
                            <span className="pb-1 text-sm text-muted-foreground">
                                courses
                            </span>
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Learning pathways available across the platform
                        </p>
                        <div className="mt-auto grid grid-cols-2 gap-3 pt-6">
                            <div className="rounded-2xl bg-background p-4">
                                <div className="flex items-center gap-2 text-muted-foreground">
                                    <BookOpen className="size-4" />
                                    <span className="text-xs font-medium">
                                        Modules
                                    </span>
                                </div>
                                <p className="mt-2 text-2xl font-semibold tracking-tight text-foreground">
                                    {stats.modules.toLocaleString()}
                                </p>
                            </div>
                            <div className="rounded-2xl bg-background p-4">
                                <div className="flex items-center gap-2 text-muted-foreground">
                                    <FilePlus2 className="size-4" />
                                    <span className="text-xs font-medium">
                                        Lessons
                                    </span>
                                </div>
                                <p className="mt-2 text-2xl font-semibold tracking-tight text-foreground">
                                    {stats.lessons.toLocaleString()}
                                </p>
                            </div>
                        </div>
                    </article>

                    <article className="relative flex min-h-[19rem] flex-col overflow-hidden rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 p-5 text-primary-foreground shadow-sm sm:p-6 xl:col-span-3">
                        <div className="absolute -top-14 -right-14 size-44 rounded-full border-[24px] border-primary-foreground/15" />
                        <div className="relative flex items-center justify-between gap-3">
                            <div>
                                <p className="text-xs font-semibold tracking-wide text-primary-foreground/80 uppercase">
                                    Community
                                </p>
                                <h2 className="mt-1 text-lg font-semibold">
                                    People
                                </h2>
                            </div>
                            <UsersRound className="size-5 text-primary-foreground/80" />
                        </div>
                        <p className="relative mt-8 text-5xl font-semibold tracking-tight">
                            {stats.users.toLocaleString()}
                        </p>
                        <p className="relative mt-1 text-sm text-primary-foreground/80">
                            total user accounts
                        </p>
                        <div className="relative mt-auto flex items-center justify-between gap-3 border-t border-primary-foreground/20 pt-4">
                            <div>
                                <p className="text-xs text-primary-foreground/80">
                                    Students
                                </p>
                                <p className="mt-0.5 text-lg font-semibold">
                                    {stats.students.toLocaleString()}
                                </p>
                            </div>
                            <Link
                                href="/admin/users"
                                aria-label="Manage users"
                                className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-foreground/15 text-primary-foreground transition hover:bg-primary-foreground/25"
                            >
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </article>

                    <div className="grid gap-4 sm:grid-cols-2 xl:col-span-3 xl:grid-cols-1">
                        <Link
                            href="/admin/enrollments"
                            className="group flex min-h-36 flex-col justify-between rounded-3xl border border-border/80 bg-card p-5 shadow-sm shadow-foreground/[0.03] transition hover:border-primary/30"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-sm font-semibold text-foreground">
                                    Enrollments
                                </span>
                                <span className="flex size-8 items-center justify-center rounded-full bg-warning/10 text-warning">
                                    <ClipboardList className="size-4" />
                                </span>
                            </div>
                            <div className="flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-3xl font-semibold tracking-tight text-foreground">
                                        {stats.enrollments.toLocaleString()}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        course assignments
                                    </p>
                                </div>
                                <ArrowRight className="mb-1 size-4 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-primary" />
                            </div>
                        </Link>
                        <Link
                            href="/admin/catalog"
                            className="group flex min-h-36 flex-col justify-between rounded-3xl border border-border/80 bg-card p-5 shadow-sm shadow-foreground/[0.03] transition hover:border-primary/30"
                        >
                            <div className="flex items-center justify-between gap-3">
                                <span className="text-sm font-semibold text-foreground">
                                    Course modules
                                </span>
                                <span className="flex size-8 items-center justify-center rounded-full bg-info/10 text-info">
                                    <BookOpen className="size-4" />
                                </span>
                            </div>
                            <div className="flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-3xl font-semibold tracking-tight text-foreground">
                                        {stats.modules.toLocaleString()}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        learning sections
                                    </p>
                                </div>
                                <ArrowRight className="mb-1 size-4 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-primary" />
                            </div>
                        </Link>
                    </div>
                </section>

                <section className="grid items-start gap-4 xl:grid-cols-12">
                    <div className="overflow-hidden rounded-3xl border border-border/80 bg-card shadow-sm shadow-foreground/[0.03] xl:col-span-5">
                        <div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
                            <div>
                                <h2 className="font-semibold text-foreground">
                                    Latest courses
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Recently added to the catalog
                                </p>
                            </div>
                            <Link
                                href="/admin/catalog"
                                className="inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-primary transition hover:text-primary"
                            >
                                View all <ArrowRight className="size-3.5" />
                            </Link>
                        </div>
                        {courses.length ? (
                            <div className="divide-y divide-border">
                                {courses.map((course) => (
                                    <Link
                                        key={course.id}
                                        href={`/courses/${course.slug}`}
                                        className="group flex min-w-0 items-center gap-3 px-5 py-3.5 transition hover:bg-background/70"
                                    >
                                        {course.banner_url ? (
                                            <img
                                                src={course.banner_url}
                                                alt=""
                                                className="size-12 shrink-0 rounded-xl object-cover"
                                            />
                                        ) : (
                                            <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                                                <BookOpen className="size-5" />
                                            </span>
                                        )}
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate text-sm font-semibold text-foreground group-hover:text-primary">
                                                {course.title}
                                            </span>
                                            <span className="mt-1 block truncate text-xs text-muted-foreground">
                                                {course.level} ·{' '}
                                                {course.summary}
                                            </span>
                                        </span>
                                        <ArrowRight className="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-1 group-hover:text-primary" />
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <div className="px-5 py-10 text-center">
                                <BookOpen className="mx-auto size-6 text-muted-foreground" />
                                <p className="mt-3 text-sm font-medium text-foreground">
                                    No courses available
                                </p>
                                <Link
                                    href="/admin/catalog"
                                    className="mt-2 inline-flex text-sm font-semibold text-primary hover:underline"
                                >
                                    Open course catalog
                                </Link>
                            </div>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-3xl border border-border/80 bg-card shadow-sm shadow-foreground/[0.03] xl:col-span-4">
                        <div className="flex items-center justify-between gap-3 border-b border-border px-5 py-4">
                            <div>
                                <h2 className="font-semibold text-foreground">
                                    Recent enrollments
                                </h2>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Latest student course assignments
                                </p>
                            </div>
                            <Link
                                href="/admin/enrollments"
                                className="inline-flex shrink-0 items-center gap-1 text-sm font-semibold text-primary transition hover:text-primary"
                            >
                                View all <ArrowRight className="size-3.5" />
                            </Link>
                        </div>
                        {recentEnrollments.length ? (
                            <div className="divide-y divide-border">
                                {recentEnrollments.map((enrollment) => (
                                    <div
                                        key={enrollment.id}
                                        className="flex items-center justify-between gap-3 px-5 py-3.5 transition hover:bg-background/70"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-semibold text-primary">
                                                {enrollment.student
                                                    .split(/\s+/)
                                                    .map((part) => part[0])
                                                    .slice(0, 2)
                                                    .join('')
                                                    .toUpperCase()}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-foreground">
                                                    {enrollment.student}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {enrollment.email}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="min-w-0 text-right">
                                            <Link
                                                href={enrollment.course_url}
                                                className="block truncate text-sm font-medium text-primary hover:underline"
                                            >
                                                {enrollment.course}
                                            </Link>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {enrollment.enrolled_at}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="px-5 py-10 text-center">
                                <ClipboardList className="mx-auto size-6 text-muted-foreground" />
                                <p className="mt-3 text-sm font-medium text-foreground">
                                    No enrollments yet
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Enroll a learner to see activity here.
                                </p>
                                <Link
                                    href="/admin/enrollments"
                                    className="mt-4 inline-flex text-sm font-semibold text-primary hover:underline"
                                >
                                    Go to enrollments
                                </Link>
                            </div>
                        )}
                    </div>

                    <aside className="overflow-hidden rounded-3xl border border-border/80 bg-card shadow-sm shadow-foreground/[0.03] xl:col-span-3">
                        <div className="border-b border-border px-5 py-4">
                            <h2 className="font-semibold text-foreground">
                                Quick access
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Common administration tasks
                            </p>
                        </div>
                        <div className="space-y-1 p-3">
                            <Link
                                href="/admin/users"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-background"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-accent text-primary">
                                    <UsersRound className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-foreground">
                                        Manage users
                                    </span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                        {stats.students} student accounts
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-muted-foreground" />
                            </Link>
                            <Link
                                href="/admin/catalog"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-background"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-info/10 text-info">
                                    <BookOpen className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-foreground">
                                        Learning catalog
                                    </span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                        {stats.modules} course modules ·{' '}
                                        {stats.courses} courses
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-muted-foreground" />
                            </Link>
                            <Link
                                href="/admin/enrollments"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-background"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-warning/10 text-warning">
                                    <GraduationCap className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-foreground">
                                        Assign learners
                                    </span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                        Manage course enrollments
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-muted-foreground" />
                            </Link>
                        </div>
                        <div className="mx-5 mb-5 flex items-center justify-between rounded-2xl bg-accent/80 px-4 py-3">
                            <span className="min-w-0">
                                <span className="block text-xs font-medium text-primary">
                                    Learning content
                                </span>
                                <span className="mt-0.5 block text-xs text-primary/70">
                                    {stats.lessons} lessons across{' '}
                                    {stats.courses} courses
                                </span>
                            </span>
                            <Link
                                href="/admin/catalog"
                                aria-label="Manage learning content"
                                className="flex size-8 items-center justify-center rounded-lg bg-card text-primary shadow-sm transition hover:bg-accent"
                            >
                                <ArrowRight className="size-4" />
                            </Link>
                        </div>
                    </aside>
                </section>
            </div>
        </>
    );
}
