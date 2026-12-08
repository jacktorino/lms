import { Head, Link } from "@inertiajs/react";
import {
    ArrowRight,
    BookOpen,
    ClipboardList,
    FilePlus2,
    GraduationCap,
    Plus,
    Sparkles,
    UsersRound,
} from "lucide-react";

type Props = {
    stats: {
        users: number;
        students: number;
        teachers: number;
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

const overviewCards = [
    {
        key: "users",
        label: "Total users",
        icon: UsersRound,
        href: "/admin/users",
        tint: "bg-emerald-50 text-emerald-800",
    },
    {
        key: "courses",
        label: "Courses",
        icon: BookOpen,
        href: "/admin/catalog",
        tint: "bg-blue-50 text-blue-700",
    },
    {
        key: "lessons",
        label: "Lessons",
        icon: FilePlus2,
        href: "/admin/catalog",
        tint: "bg-violet-50 text-violet-700",
    },
    {
        key: "enrollments",
        label: "Enrollments",
        icon: ClipboardList,
        href: "/admin/enrollments",
        tint: "bg-amber-50 text-amber-700",
    },
] as const;

function formatDayAndDate(date = new Date()): string {
    return new Intl.DateTimeFormat("en-US", {
        weekday: "long",
        year: "numeric",
        month: "long",
        day: "numeric",
    }).format(date);
    // Example output: "Tuesday, December 8, 2026"
}

function getTimeGreeting(date = new Date()): string {
    const hour = date.getHours();

    if (hour < 12) return "Good morning";
    if (hour < 18) return "Good afternoon";
    return "Good evening";
}

export default function AdminDashboard({
    stats,
    recentEnrollments,
    courses,
    auth,
}: Props) {
    const firstName = auth.user.name.split(" ")[0];
    const greeting = getTimeGreeting();
    const formattedDate = formatDayAndDate();
    return (
        <>
            <Head title="Admin dashboard" />
            <div className="p-3">
                <header className="">
                    <div className="relative max-w-2xl p-2">
                        <h1 className="text-[40px] font-semibold text-dark">
                            {firstName
                                ? `${greeting}, ${firstName}`
                                : `${greeting} · University of the Visayas Lifelong Learning`}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {formattedDate}
                        </p>
                    </div>
                </header>
                <section
                    aria-label="LMS summary"
                    className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4 "
                >
                    {overviewCards.map(
                        ({ key, label, icon: Icon, href, tint }) => (
                            <Link
                                key={key}
                                href={href}
                                className="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.02] transition hover:-translate-y-0.5 hover:border-emerald-200 hover:shadow-md"
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="mt-0.5 block text-sm text-slate-500">
                                        {label}
                                    </span>
                                    <span className="block text-4xl font-semibold tracking-tight text-slate-900">
                                        {stats[key]}
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-slate-300 transition group-hover:translate-x-1 group-hover:text-emerald-700" />
                            </Link>
                        ),
                    )}
                </section>

                <section className="mt-7">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {courses.map((course) => (
                            <Link
                                key={course.id}
                                href={`/courses/${course.slug}`}
                                className="group overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:border-emerald-200 hover:shadow-lg"
                            >
                                <div className="relative h-28 overflow-hidden bg-gradient-to-br from-emerald-100 to-teal-50">
                                    {course.banner_url ? (
                                        <img
                                            src={course.banner_url}
                                            alt=""
                                            className="size-full object-cover transition duration-300 group-hover:scale-105"
                                        />
                                    ) : (
                                        <BookOpen className="absolute left-4 bottom-4 size-7 text-emerald-800/40" />
                                    )}
                                    <span className="absolute top-3 left-3 rounded-full bg-white/90 px-2 py-1 text-[9px] font-bold text-emerald-800">
                                        Micro-credential Course
                                    </span>
                                </div>
                                <div className="p-4">
                                    <p className="text-[10px] font-bold tracking-wide text-emerald-700 uppercase">
                                        Self-paced · {course.level}
                                    </p>
                                    <h3 className="mt-1.5 line-clamp-2 text-sm font-semibold leading-5 text-slate-900 group-hover:text-emerald-800">
                                        {course.title}
                                    </h3>
                                    <p className="mt-2 line-clamp-2 text-xs leading-5 text-slate-500">
                                        {course.summary}
                                    </p>
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>

                <section className="mt-7 grid items-start gap-5 xl:grid-cols-[minmax(0,1.7fr)_minmax(260px,0.8fr)]">
                    <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm shadow-slate-900/[0.02]">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                            <div>
                                <h2 className="font-semibold text-slate-900">
                                    Recent enrollments
                                </h2>
                                <p className="mt-1 text-xs text-slate-500">
                                    Latest student course assignments
                                </p>
                            </div>
                            <Link
                                href="/admin/enrollments"
                                className="inline-flex items-center gap-1 text-sm font-semibold text-emerald-800 transition hover:text-emerald-950"
                            >
                                View all <ArrowRight className="size-3.5" />
                            </Link>
                        </div>
                        {recentEnrollments.length ? (
                            <div className="divide-y divide-slate-100">
                                {recentEnrollments.map((enrollment) => (
                                    <div
                                        key={enrollment.id}
                                        className="flex flex-wrap items-center justify-between gap-3 px-5 py-4 transition hover:bg-slate-50/70"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-xs font-semibold text-emerald-800">
                                                {enrollment.student
                                                    .split(/\s+/)
                                                    .map((part) => part[0])
                                                    .slice(0, 2)
                                                    .join("")
                                                    .toUpperCase()}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-semibold text-slate-900">
                                                    {enrollment.student}
                                                </p>
                                                <p className="truncate text-xs text-slate-500">
                                                    {enrollment.email}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="min-w-0 text-right">
                                            <Link
                                                href={enrollment.course_url}
                                                className="block truncate text-sm font-medium text-emerald-800 hover:underline"
                                            >
                                                {enrollment.course}
                                            </Link>
                                            <p className="mt-0.5 text-xs text-slate-500">
                                                {enrollment.enrolled_at}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="px-5 py-10 text-center">
                                <span className="mx-auto flex size-11 items-center justify-center rounded-full bg-slate-50 text-slate-400">
                                    <ClipboardList className="size-5" />
                                </span>
                                <p className="mt-3 text-sm font-medium text-slate-700">
                                    No enrollments yet
                                </p>
                                <p className="mt-1 text-xs text-slate-500">
                                    Enroll a learner to see activity here.
                                </p>
                                <Link
                                    href="/admin/enrollments"
                                    className="mt-4 inline-flex text-sm font-semibold text-emerald-800 hover:underline"
                                >
                                    Go to enrollments
                                </Link>
                            </div>
                        )}
                    </div>

                    <aside className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm shadow-slate-900/[0.02]">
                        <div className="border-b border-slate-100 px-5 py-4">
                            <h2 className="font-semibold text-slate-900">
                                Quick access
                            </h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Common administration tasks
                            </p>
                        </div>
                        <div className="p-3">
                            <Link
                                href="/admin/users"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-slate-50"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-800">
                                    <UsersRound className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-slate-800">
                                        Manage users
                                    </span>
                                    <span className="mt-0.5 block text-xs text-slate-500">
                                        {stats.students} students ·{" "}
                                        {stats.teachers} teachers
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-slate-300" />
                            </Link>
                            <Link
                                href="/admin/catalog"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-slate-50"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-blue-50 text-blue-700">
                                    <BookOpen className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-slate-800">
                                        Learning catalog
                                    </span>
                                    <span className="mt-0.5 block text-xs text-slate-500">
                                        {stats.modules} course modules ·{" "}
                                        {stats.courses} courses
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-slate-300" />
                            </Link>
                            <Link
                                href="/admin/enrollments"
                                className="flex items-center gap-3 rounded-xl p-3 transition hover:bg-slate-50"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                                    <GraduationCap className="size-4" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-slate-800">
                                        Assign learners
                                    </span>
                                    <span className="mt-0.5 block text-xs text-slate-500">
                                        Manage course enrollments
                                    </span>
                                </span>
                                <ArrowRight className="size-4 text-slate-300" />
                            </Link>
                        </div>
                        <div className="mx-5 mb-5 flex items-center justify-between rounded-xl bg-emerald-50/80 px-4 py-3">
                            <span>
                                <span className="block text-xs font-medium text-emerald-900">
                                    Learning content
                                </span>
                                <span className="mt-0.5 block text-xs text-emerald-800/70">
                                    {stats.lessons} lessons across{" "}
                                    {stats.courses} courses
                                </span>
                            </span>
                            <Link
                                href="/admin/catalog"
                                aria-label="Manage learning content"
                                className="flex size-8 items-center justify-center rounded-lg bg-white text-emerald-800 shadow-sm transition hover:bg-emerald-100"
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
