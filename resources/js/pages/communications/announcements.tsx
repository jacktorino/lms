import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Megaphone, Send } from 'lucide-react';
import type { FormEvent } from 'react';

type Announcement = {
    id: number;
    title: string;
    body: string;
    author: string;
    published_at: string;
};
type Props = {
    announcements: Announcement[];
    is_admin: boolean;
    store_url: string;
};

const fieldClass =
    'mt-1.5 w-full rounded-xl border border-border bg-card px-3.5 py-3 text-sm text-foreground outline-none focus:border-primary focus:ring-2 focus:ring-primary/10';

export default function AnnouncementsPage({
    announcements,
    is_admin,
    store_url,
}: Props) {
    const form = useForm({ title: '', body: '' });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post(store_url, {
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title="Announcements" />
            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href="/dashboard"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to learning
                </Link>
                <header className="mt-5 rounded-3xl bg-gradient-to-br from-primary via-primary/85 to-primary/70 p-6 text-primary-foreground sm:p-8">
                    <div className="flex items-center gap-2 text-sm font-medium text-primary-foreground/80">
                        <Megaphone className="size-4" />
                        Learning community
                    </div>
                    <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                        Announcements
                    </h1>
                    <p className="mt-2 text-sm text-primary-foreground/80">
                        Updates and important information from the learning
                        team.
                    </p>
                </header>

                {is_admin && (
                    <form
                        onSubmit={submit}
                        className="mt-6 space-y-3 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                    >
                        <h2 className="text-lg font-semibold text-foreground">
                            Publish an announcement
                        </h2>
                        <label className="block text-sm font-medium text-foreground">
                            Title
                            <input
                                required
                                maxLength={200}
                                value={form.data.title}
                                onChange={(event) =>
                                    form.setData('title', event.target.value)
                                }
                                className={fieldClass}
                            />
                            {form.errors.title && (
                                <span className="mt-1 block text-xs text-destructive">
                                    {form.errors.title}
                                </span>
                            )}
                        </label>
                        <label className="block text-sm font-medium text-foreground">
                            Announcement
                            <textarea
                                required
                                maxLength={20000}
                                rows={5}
                                value={form.data.body}
                                onChange={(event) =>
                                    form.setData('body', event.target.value)
                                }
                                className={fieldClass}
                            />
                            {form.errors.body && (
                                <span className="mt-1 block text-xs text-destructive">
                                    {form.errors.body}
                                </span>
                            )}
                        </label>
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                            >
                                <Send className="size-4" />
                                {form.processing
                                    ? 'Publishing…'
                                    : 'Publish announcement'}
                            </button>
                        </div>
                    </form>
                )}

                <section className="mt-6 space-y-3">
                    {announcements.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-border bg-card px-6 py-12 text-center">
                            <Megaphone className="mx-auto size-9 text-muted-foreground" />
                            <h2 className="mt-3 font-semibold text-foreground">
                                No announcements
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                New updates will appear here.
                            </p>
                        </div>
                    ) : (
                        announcements.map((announcement) => (
                            <article
                                key={announcement.id}
                                className="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
                            >
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <h2 className="text-lg font-semibold text-foreground">
                                        {announcement.title}
                                    </h2>
                                    <time
                                        dateTime={announcement.published_at}
                                        className="text-xs text-muted-foreground"
                                    >
                                        {new Date(
                                            announcement.published_at,
                                        ).toLocaleString()}
                                    </time>
                                </div>
                                <p className="mt-1 text-xs font-medium text-primary">
                                    {announcement.author}
                                </p>
                                <p className="mt-4 text-sm leading-6 whitespace-pre-wrap text-foreground">
                                    {announcement.body}
                                </p>
                            </article>
                        ))
                    )}
                </section>
            </main>
        </>
    );
}
