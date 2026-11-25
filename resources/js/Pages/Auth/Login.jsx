import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { GraduationCap, ShieldCheck, AlertCircle, Loader2 } from 'lucide-react';
import { AuthSplitLayout } from '@/components/auth/AuthSplitLayout';
import { PasswordInput } from '@/components/auth/PasswordInput';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Field,
    FieldDescription,
    FieldGroup,
    FieldLabel,
    FieldSeparator,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export default function Login({ status }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthSplitLayout title="Sign In - School Management System">
            <form onSubmit={handleSubmit}>
                <FieldGroup>
                    <div className="flex flex-col items-center gap-2 text-center">
                        <div className="inline-flex items-center justify-center rounded-md bg-primary p-2.5 text-primary-foreground shadow-xs">
                            <GraduationCap className="h-6 w-6" />
                        </div>
                        <h1 className="text-2xl font-bold">Welcome back</h1>
                        <p className="text-balance text-sm text-muted-foreground">
                            Login to your SMS Portal account
                        </p>
                    </div>

                    {status && (
                        <div className="flex items-center gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-600 dark:text-emerald-400">
                            <ShieldCheck className="h-4 w-4 shrink-0" />
                            <span>{status}</span>
                        </div>
                    )}

                    {errors.email && (
                        <div className="flex items-center gap-2 rounded-md border border-destructive/30 bg-destructive/10 p-3 text-xs text-destructive">
                            <AlertCircle className="h-4 w-4 shrink-0" />
                            <span>{errors.email}</span>
                        </div>
                    )}

                    <Field>
                        <FieldLabel htmlFor="email">Email</FieldLabel>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="username"
                            autoFocus
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="operator@school.edu.pk"
                        />
                    </Field>

                    <Field>
                        <div className="flex items-center">
                            <FieldLabel htmlFor="password">Password</FieldLabel>
                            <Link
                                href="/forgot-password"
                                className="ml-auto text-sm underline-offset-2 hover:underline"
                            >
                                Forgot your password?
                            </Link>
                        </div>
                        <PasswordInput
                            id="password"
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            error={errors.password}
                        />
                    </Field>

                    <div className="flex items-center justify-between">
                        <label className="flex cursor-pointer select-none items-center gap-2 text-sm text-muted-foreground">
                            <Checkbox
                                id="remember"
                                checked={data.remember}
                                onCheckedChange={(checked) => setData('remember', !!checked)}
                            />
                            <span>Remember this device</span>
                        </label>
                    </div>

                    <Field>
                        <Button type="submit" disabled={processing} className="w-full">
                            {processing ? (
                                <>
                                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    <span>Authenticating...</span>
                                </>
                            ) : (
                                <span>Login</span>
                            )}
                        </Button>
                    </Field>
                </FieldGroup>
            </form>
        </AuthSplitLayout>
    );
}