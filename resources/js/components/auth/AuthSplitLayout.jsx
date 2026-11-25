import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { FieldDescription } from '@/components/ui/field';

export function AuthSplitLayout({
    title,
    children,
    media,
    showLegalFooter = true,
    className,
}) {
    const { system_settings } = usePage().props;

    const schoolLogoUrl =
        system_settings?.logo_url ||
        (system_settings?.logo_path
            ? `/storage/${system_settings.logo_path}`
            : '/storage/settings/school_logo.png');

    return (
        <div className={cn('grid min-h-svh w-full lg:grid-cols-2', className)}>
            {title && <Head title={title} />}

            {/* Left Half: Form Column */}
            <div className="flex flex-col justify-between bg-background p-6 md:p-10">
                <div className="flex flex-1 items-center justify-center">
                    <div className="w-full max-w-md">{children}</div>
                </div>

                {showLegalFooter && (
                    <FieldDescription className="mt-6 text-center">
                        By clicking continue, you agree to our{' '}
                        <a href="/terms" className="underline underline-offset-4">
                            Terms of Service
                        </a>{' '}
                        and{' '}
                        <a href="/privacy" className="underline underline-offset-4">
                            Privacy Policy
                        </a>
                        .
                    </FieldDescription>
                )}
            </div>

            {/* Right Half: Full-Bleed Image / Logo Column */}
            <div className="relative hidden bg-muted lg:flex lg:flex-col lg:items-center lg:justify-center">
                {media ?? (
                    <div className="flex h-full w-full flex-col items-center justify-center gap-6 p-10">
                        <img
                            src={schoolLogoUrl}
                            alt="School Logo"
                            className="max-h-64 max-w-xs object-contain drop-shadow-md"
                            onError={(e) => {
                                e.currentTarget.style.display = 'none';
                            }}
                        />
                        {system_settings?.school_name && (
                            <p className="text-center text-xl font-semibold text-muted-foreground">
                                {system_settings.school_name}
                            </p>
                        )}
                        {system_settings?.school_tagline && (
                            <p className="text-center text-sm text-muted-foreground">
                                {system_settings.school_tagline}
                            </p>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}