import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Send, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';

type Message = {
    id: number;
    body: string;
    sent_at: string;
    is_mine: boolean;
};
type Props = {
    participant: { id: number; name: string; role: string };
    messages: Message[];
    store_url: string;
};

export default function ConversationPage({
    participant,
    messages,
    store_url,
}: Props) {
    const form = useForm({ body: '' });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post(store_url, {
            onSuccess: () => form.reset('body'),
        });
    }

    return (
        <>
            <Head title={`Message ${participant.name}`} />
            <main className="mx-auto flex min-h-[calc(100vh-7rem)] max-w-4xl flex-col px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href="/messages"
                    className="inline-flex w-fit items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary"
                >
                    <ArrowLeft className="size-4" />
                    Back to messages
                </Link>
                <header className="mt-5 flex items-center gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm">
                    <span className="flex size-11 items-center justify-center rounded-full bg-accent text-primary">
                        <UserRound className="size-5" />
                    </span>
                    <div>
                        <h1 className="font-semibold text-foreground">
                            {participant.name}
                        </h1>
                        <p className="text-xs text-muted-foreground capitalize">
                            {participant.role}
                        </p>
                    </div>
                </header>

                <section
                    aria-label="Conversation"
                    className="mt-4 flex-1 space-y-3 rounded-2xl border border-border bg-background p-4 sm:p-6"
                >
                    {messages.length === 0 ? (
                        <p className="py-12 text-center text-sm text-muted-foreground">
                            Send a message to start this conversation.
                        </p>
                    ) : (
                        messages.map((message) => (
                            <article
                                key={message.id}
                                className={`flex ${message.is_mine ? 'justify-end' : 'justify-start'}`}
                            >
                                <div
                                    className={`max-w-[85%] rounded-2xl px-4 py-3 sm:max-w-[75%] ${message.is_mine ? 'rounded-br-sm bg-primary text-primary-foreground' : 'rounded-bl-sm border border-border bg-card text-foreground'}`}
                                >
                                    <p className="text-sm leading-6 whitespace-pre-wrap">
                                        {message.body}
                                    </p>
                                    <time
                                        dateTime={message.sent_at}
                                        className={`mt-2 block text-right text-[11px] ${message.is_mine ? 'text-primary-foreground/80' : 'text-muted-foreground'}`}
                                    >
                                        {new Date(
                                            message.sent_at,
                                        ).toLocaleString()}
                                    </time>
                                </div>
                            </article>
                        ))
                    )}
                </section>

                <form
                    onSubmit={submit}
                    className="mt-4 rounded-2xl border border-border bg-card p-3 shadow-sm"
                >
                    <label className="sr-only" htmlFor="message-body">
                        Message
                    </label>
                    <textarea
                        id="message-body"
                        required
                        maxLength={5000}
                        rows={3}
                        value={form.data.body}
                        onChange={(event) =>
                            form.setData('body', event.target.value)
                        }
                        placeholder="Write a private message…"
                        className="w-full resize-y border-0 px-2 py-1 text-sm text-foreground outline-none placeholder:text-muted-foreground focus:ring-0"
                    />
                    {form.errors.body && (
                        <p className="px-2 text-xs text-destructive">
                            {form.errors.body}
                        </p>
                    )}
                    <div className="flex justify-end border-t border-border pt-3">
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex h-9 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                        >
                            <Send className="size-4" />
                            Send
                        </button>
                    </div>
                </form>
            </main>
        </>
    );
}
