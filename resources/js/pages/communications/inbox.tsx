import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Inbox, UserRound } from 'lucide-react';

type Conversation = {
    id: number;
    name: string;
    role: string;
    last_message: string;
    sent_at: string;
    url: string;
};
type Contact = { id: number; name: string; url: string };
type Props = {
    conversations: Conversation[];
    administrators: Contact[];
};

export default function InboxPage({ conversations, administrators }: Props) {
    return (
        <>
            <Head title="Messages" />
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
                        <Inbox className="size-4" />
                        Private conversations
                    </div>
                    <h1 className="mt-3 text-3xl font-semibold tracking-tight">
                        Messages
                    </h1>
                    <p className="mt-2 text-sm text-primary-foreground/80">
                        Conversations are visible only to their participants.
                    </p>
                </header>

                {administrators.length > 0 && (
                    <section className="mt-6 rounded-2xl border border-primary/30 bg-accent p-5">
                        <h2 className="font-semibold text-primary">
                            Contact an administrator
                        </h2>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {administrators.map((admin) => (
                                <Link
                                    key={admin.id}
                                    href={admin.url}
                                    className="inline-flex h-9 items-center gap-2 rounded-xl border border-primary/30 bg-card px-3 text-sm font-medium text-primary hover:bg-accent"
                                >
                                    <UserRound className="size-4" />
                                    {admin.name}
                                </Link>
                            ))}
                        </div>
                    </section>
                )}

                <section className="mt-6 space-y-3">
                    <h2 className="text-lg font-semibold text-foreground">
                        Recent conversations
                    </h2>
                    {conversations.length === 0 ? (
                        <div className="rounded-2xl border border-dashed border-border bg-card px-6 py-10 text-center">
                            <Inbox className="mx-auto size-8 text-muted-foreground" />
                            <p className="mt-2 text-sm text-muted-foreground">
                                Your conversations will appear here.
                            </p>
                        </div>
                    ) : (
                        conversations.map((conversation) => (
                            <Link
                                key={conversation.id}
                                href={conversation.url}
                                className="flex items-center gap-4 rounded-2xl border border-border bg-card p-4 shadow-sm transition hover:border-primary/30 hover:bg-accent/30 sm:p-5"
                            >
                                <span className="flex size-11 shrink-0 items-center justify-center rounded-full bg-accent text-primary">
                                    <UserRound className="size-5" />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="flex flex-wrap items-baseline justify-between gap-2">
                                        <span className="font-semibold text-foreground">
                                            {conversation.name}
                                        </span>
                                        <time
                                            dateTime={conversation.sent_at}
                                            className="text-xs text-muted-foreground"
                                        >
                                            {new Date(
                                                conversation.sent_at,
                                            ).toLocaleString()}
                                        </time>
                                    </span>
                                    <span className="mt-1 block truncate text-sm text-muted-foreground">
                                        {conversation.last_message}
                                    </span>
                                </span>
                                <ArrowRight className="size-4 shrink-0 text-muted-foreground" />
                            </Link>
                        ))
                    )}
                </section>
            </main>
        </>
    );
}
