import React from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';

const TONE_CLASSES = {
    default: 'text-foreground',
    primary: 'text-primary',
    success: 'text-success',
    warning: 'text-warning',
    info: 'text-info',
    destructive: 'text-destructive',
};

/**
 * Standard KPI tile used across module pages.
 *
 * @param {{ label: string, value: React.ReactNode, hint?: React.ReactNode, icon?: React.ElementType, tone?: keyof typeof TONE_CLASSES, className?: string }} props
 */
export default function StatCard({ label, value, hint, icon: Icon, tone = 'default', className }) {
    const toneClass = TONE_CLASSES[tone] || TONE_CLASSES.default;

    return (
        <Card className={cn('border-border bg-card text-card-foreground shadow-xs', className)}>
            <CardContent className="p-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">{label}</span>
                    {Icon && <Icon className={cn('h-4 w-4 shrink-0', toneClass)} />}
                </div>
                <div className="mt-2 flex items-baseline justify-between gap-2">
                    <span className={cn('font-mono text-xl font-bold', toneClass)}>{value}</span>
                    {hint && <span className="text-xs text-muted-foreground">{hint}</span>}
                </div>
            </CardContent>
        </Card>
    );
}
