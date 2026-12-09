import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Award } from 'lucide-react';

type Props = {
    course: string;
    assessment: string;
    recipient: string;
    certificate_code: string;
    issued_at: string;
};

export default function CertificatePage({
    course,
    assessment,
    recipient,
    certificate_code,
    issued_at,
}: Props) {
    return (
        <>
            <Head title="Certificate of completion" />
            <main className="mx-auto max-w-4xl px-4 py-8 sm:px-7 lg:px-10">
                <Link
                    href="/dashboard"
                    className="inline-flex items-center gap-2 text-sm font-medium text-muted-foreground hover:text-primary print:hidden"
                >
                    <ArrowLeft className="size-4" />
                    Back to learning
                </Link>
                <article className="relative mt-5 overflow-hidden border-[10px] border-double border-primary bg-card px-6 py-12 text-center shadow-xl sm:px-12 sm:py-16">
                    <div
                        aria-hidden="true"
                        className="absolute inset-3 border border-primary/20"
                    />
                    <div className="relative">
                        <Award className="mx-auto size-12 text-primary" />
                        <p className="mt-5 text-xs font-bold tracking-[0.3em] text-primary uppercase">
                            Certificate of achievement
                        </p>
                        <h1 className="mt-5 text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            Certificate of completion
                        </h1>
                        <p className="mt-6 text-sm text-muted-foreground">
                            This certificate is presented to
                        </p>
                        <p className="mt-2 text-3xl font-semibold text-primary">
                            {recipient}
                        </p>
                        <p className="mx-auto mt-5 max-w-xl text-sm leading-6 text-muted-foreground">
                            for successfully passing the assessment
                        </p>
                        <h2 className="mt-2 text-xl font-semibold text-foreground">
                            {assessment}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">{course}</p>
                        <div className="mx-auto mt-8 h-px max-w-xs bg-primary/30" />
                        <p className="mt-4 text-xs text-muted-foreground">
                            Issued {issued_at}
                        </p>
                        <p className="mt-1 text-[11px] tracking-wide text-muted-foreground">
                            Certificate ID: {certificate_code}
                        </p>
                    </div>
                </article>
                <div className="mt-5 flex justify-center print:hidden">
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-10 items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                    >
                        Print certificate
                    </button>
                </div>
            </main>
        </>
    );
}
