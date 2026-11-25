import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { GraduationCap, ShieldCheck, Sparkles, CheckCircle2, Loader2 } from 'lucide-react';
import { AuthSplitLayout } from '@/components/auth/AuthSplitLayout';
import { PasswordInput } from '@/components/auth/PasswordInput';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldGroup,
    FieldLabel,
    FieldSeparator,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post('/register', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthSplitLayout title="Initial Administrator Setup - SMS">
            <form onSubmit={handleSubmit}>
                <FieldGroup>
                    <div className="flex flex-col items-center gap-2 text-center">
                        <div className="inline-flex items-center justify-center rounded-md bg-primary p-2.5 text-primary-foreground shadow-xs">
                            <GraduationCap className="h-6 w-6" />
                        </div>
                        <h1 className="text-2xl font-bold">Create Master Administrator</h1>
                        <p className="text-balance text-xs text-muted-foreground">
                            No active users exist yet. Configure the primary account to bootstrap the portal.
                        </p>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="first_name">First Name</FieldLabel>
                            <Input
                                id="first_name"
                                type="text"
                                name="first_name"
                                required
                                autoFocus
                                value={data.first_name}
                                onChange={(e) => setData('first_name', e.target.value)}
                                placeholder="Mazhar"
                            />
                            {errors.first_name && (
                                <p className="text-xs text-destructive">{errors.first_name}</p>
                            )}
                        </Field>

                        <Field>
                            <FieldLabel htmlFor="last_name">Last Name</FieldLabel>
                            <Input
                                id="last_name"
                                type="text"
                                name="last_name"
                                required
                                value={data.last_name}
                                onChange={(e) => setData('last_name', e.target.value)}
                                placeholder="Ali"
                            />
                            {errors.last_name && (
                                <p className="text-xs text-destructive">{errors.last_name}</p>
                            )}
                        </Field>
                    </div>

                    <Field>
                        <FieldLabel htmlFor="email">Administrative Email</FieldLabel>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            autoComplete="username"
                            required
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="admin@school.edu.pk"
                        />
                        {errors.email && (
                            <p className="text-xs text-destructive">{errors.email}</p>
                        )}
                    </Field>

                    <Field>
                        <FieldLabel htmlFor="password">Password</FieldLabel>
                        <PasswordInput
                            id="password"
                            autoComplete="new-password"
                            placeholder="Minimum 8 characters"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            error={errors.password}
                        />
                    </Field>

                    <Field>
                        <FieldLabel htmlFor="password_confirmation">Confirm Password</FieldLabel>
                        <PasswordInput
                            id="password_confirmation"
                            autoComplete="new-password"
                            placeholder="Repeat your password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            error={errors.password_confirmation}
                        />
                    </Field>

                    <Field>
                        <Button type="submit" disabled={processing} className="w-full">
                            {processing ? (
                                <>
                                    <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                    <span>Initializing System...</span>
                                </>
                            ) : (
                                <span>Initialize Administrator &amp; Sign In</span>
                            )}
                        </Button>
                    </Field>
                </FieldGroup>
            </form>
        </AuthSplitLayout>
    );
}