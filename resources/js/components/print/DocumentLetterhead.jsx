import React from 'react';
import { usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';

/**
 * Shared letterhead for every printed document, driven by System Settings
 * (logo, school name, tagline, address, phone, email, registration number).
 *
 * @param {{ title?: string, meta?: React.ReactNode, compact?: boolean, settings?: object, className?: string }} props
 */
export default function DocumentLetterhead({ title, meta, compact = false, settings: settingsOverride, className }) {
    const { props } = usePage();
    const settings = settingsOverride || props.system_settings || {};
    const logo = settings.logo_url || (settings.logo_path ? `/storage/${settings.logo_path}` : null);
    const contact = [settings.phone && `Tel: ${settings.phone}`, settings.email].filter(Boolean).join(' • ');

    return (
        <div className={cn('flex items-start justify-between gap-4 border-b-2 border-black pb-3 text-black', className)}>
            <div className="flex min-w-0 items-center gap-3">
                {logo && (
                    <img
                        src={logo}
                        alt=""
                        className={cn('shrink-0 object-contain', compact ? 'h-10 w-10' : 'h-14 w-14')}
                    />
                )}
                <div className="min-w-0">
                    <h2 className={cn('font-black uppercase leading-tight tracking-wide', compact ? 'text-base' : 'text-xl')}>
                        {settings.school_name || 'School Management System'}
                    </h2>
                    {settings.school_tagline && <p className="text-[11px] italic text-gray-600">{settings.school_tagline}</p>}
                    {settings.address && <p className="text-[11px] text-gray-600">{settings.address}</p>}
                    {contact && <p className="text-[11px] text-gray-600">{contact}</p>}
                    {settings.registration_number && (
                        <p className="text-[10px] text-gray-500">Reg. No: {settings.registration_number}</p>
                    )}
                </div>
            </div>
            {(title || meta) && (
                <div className="shrink-0 text-right">
                    {title && (
                        <p className="inline-block border border-black px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider">
                            {title}
                        </p>
                    )}
                    {meta && <div className="mt-1 space-y-0.5 text-[11px] text-gray-700">{meta}</div>}
                </div>
            )}
        </div>
    );
}
