import { Form, Head } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { LoaderCircle } from 'lucide-react';

import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Field,
    FieldDescription,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { request } from '@/routes/password';
import { store } from '@/routes/login';

type LoginFormProps = ComponentProps<'div'> & {
    canResetPassword?: boolean;
    status?: string;
};

export function LoginForm({
    className,
    canResetPassword = true,
    status,
    ...props
}: LoginFormProps) {
    return (
        <div
            className={cn(
                'flex flex-col gap-6',
                'md:relative md:left-1/2 md:w-[min(64rem,calc(100vw-3rem))] md:-translate-x-1/2',
                className,
            )}
            {...props}
        >
            <Head title="Log in" />
            <Card className="w-full min-w-0 overflow-hidden p-0">
                <CardContent className="grid min-w-0 p-0 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <Form {...store.form()} className="min-w-0 p-6 md:p-10">
                        {({ processing, errors }) => (
                            <FieldGroup>
                                <div className="flex flex-col items-center gap-2 text-center">
                                    <h1 className="text-2xl font-bold">
                                        Welcome back
                                    </h1>
                                    <p className="text-balance text-muted-foreground">
                                        Sign in to continue to your learning
                                        account.
                                    </p>
                                </div>

                                {status && (
                                    <p className="text-center text-sm font-medium text-success">
                                        {status}
                                    </p>
                                )}

                                <Field>
                                    <FieldLabel htmlFor="email">
                                        Email address
                                    </FieldLabel>
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        placeholder="you@example.com"
                                        autoComplete="username"
                                        autoFocus
                                        required
                                        aria-invalid={Boolean(errors.email)}
                                    />
                                    <InputError message={errors.email} />
                                </Field>

                                <Field>
                                    <div className="flex items-center">
                                        <FieldLabel htmlFor="password">
                                            Password
                                        </FieldLabel>
                                        {canResetPassword && (
                                            <TextLink
                                                href={request()}
                                                className="ml-auto text-sm"
                                            >
                                                Forgot your password?
                                            </TextLink>
                                        )}
                                    </div>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="current-password"
                                        required
                                        aria-invalid={Boolean(errors.password)}
                                    />
                                    <InputError message={errors.password} />
                                </Field>

                                <Field>
                                    <Button type="submit" disabled={processing}>
                                        {processing && (
                                            <LoaderCircle className="animate-spin" />
                                        )}
                                        Log in
                                    </Button>
                                </Field>

                                <FieldDescription className="text-center">
                                    Use the email address and password provided
                                    by your administrator.
                                </FieldDescription>
                            </FieldGroup>
                        )}
                    </Form>

                    <div className="relative hidden min-h-[420px] min-w-0 overflow-hidden bg-inverse md:block">
                        <div className="auth-spotlight absolute inset-0" />
                        <div className="relative flex h-full flex-col justify-end p-10 text-primary-foreground">
                            <p className="text-sm font-medium tracking-[0.2em] text-info uppercase">
                                Learning management system
                            </p>
                            <h2 className="mt-3 text-3xl font-semibold tracking-tight">
                                Keep learning. Keep growing.
                            </h2>
                            <p className="mt-3 max-w-sm text-sm text-inverse-foreground/80">
                                Access your courses, lessons, and progress from
                                one place.
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>
            <FieldDescription className="px-6 text-center">
                By continuing, you agree to our Terms of Service and Privacy
                Policy.
            </FieldDescription>
        </div>
    );
}
