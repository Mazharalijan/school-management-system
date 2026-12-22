import React from 'react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

/**
 * One mapping from domain statuses to badge tones, so a status looks the same everywhere.
 *
 * @type {Record<string, { variant: string, label: string }>}
 */
const STATUS_TONES = {
    paid: { variant: 'success', label: 'Paid' },
    pass: { variant: 'success', label: 'Pass' },
    active: { variant: 'success', label: 'Active' },
    adjusted: { variant: 'success', label: 'Adjusted' },
    printed: { variant: 'success', label: 'Printed' },
    published: { variant: 'success', label: 'Published' },
    completed: { variant: 'success', label: 'Completed' },
    partially_paid: { variant: 'warning', label: 'Partially Paid' },
    partially_adjusted: { variant: 'warning', label: 'Partially Adjusted' },
    pending_adjustment: { variant: 'warning', label: 'Pending' },
    pending: { variant: 'warning', label: 'Pending' },
    draft: { variant: 'warning', label: 'Draft' },
    invoiced: { variant: 'info', label: 'Invoiced' },
    upcoming: { variant: 'info', label: 'Upcoming' },
    ongoing: { variant: 'info', label: 'Ongoing' },
    waived: { variant: 'secondary', label: 'Waived' },
    cancelled: { variant: 'secondary', label: 'Cancelled' },
    voided: { variant: 'secondary', label: 'Voided' },
    written_off: { variant: 'secondary', label: 'Written Off' },
    inactive: { variant: 'secondary', label: 'Inactive' },
    resigned: { variant: 'secondary', label: 'Resigned' },
    unpaid: { variant: 'destructive', label: 'Unpaid' },
    overdue: { variant: 'destructive', label: 'Overdue' },
    fail: { variant: 'destructive', label: 'Fail' },
    damaged: { variant: 'destructive', label: 'Damaged' },
};

export function statusTone(status) {
    return STATUS_TONES[String(status || '').toLowerCase()]?.variant || 'outline';
}

/**
 * @param {{ status: string, label?: string, className?: string, children?: React.ReactNode }} props
 */
export default function StatusBadge({ status, label, className, children }) {
    const key = String(status || '').toLowerCase();
    const tone = STATUS_TONES[key];
    const fallbackLabel = key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    return (
        <Badge variant={tone?.variant || 'outline'} className={cn('font-semibold', className)}>
            {children ?? label ?? tone?.label ?? fallbackLabel}
        </Badge>
    );
}
