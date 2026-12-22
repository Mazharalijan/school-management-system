import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

/**
 * Confirmation dialog for money reversals (void, cancel, reverse). It always asks for a
 * reason, posts it as `field` to `url`, and shows the server's validation message.
 */
export default function ReasonDialog({
    open,
    onClose,
    url,
    field = 'reason',
    title,
    description,
    confirmLabel = 'Confirm',
    placeholder = '',
}) {
    const form = useForm({ reason: '' });

    useEffect(() => {
        if (open) {
            form.reset();
            form.clearErrors();
        }
    }, [open, url]);

    if (!open) return null;

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({ [field]: data.reason }));
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    const error = form.errors[field] || form.errors.reason;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 print:hidden">
            <form
                onSubmit={submit}
                className="bg-card text-card-foreground rounded-sm shadow-xl max-w-md w-full p-6 space-y-4 border border-border"
            >
                <div>
                    <h3 className="font-bold text-base text-foreground">{title}</h3>
                    {description && <p className="text-xs text-muted-foreground mt-1">{description}</p>}
                </div>
                <div>
                    <label htmlFor="reason-dialog-input" className="text-xs font-bold text-muted-foreground uppercase">
                        Reason *
                    </label>
                    <textarea
                        id="reason-dialog-input"
                        rows={2}
                        required
                        minLength={3}
                        value={form.data.reason}
                        onChange={(e) => form.setData('reason', e.target.value)}
                        placeholder={placeholder}
                        className="mt-1 w-full px-3 py-2 text-sm rounded-xs border border-input bg-background text-foreground"
                    />
                    {error && <p className="text-xs text-destructive mt-1">{error}</p>}
                </div>
                <div className="flex justify-end gap-2 pt-3 border-t border-border">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Keep
                    </Button>
                    <Button type="submit" variant="destructive" disabled={form.processing}>
                        {confirmLabel}
                    </Button>
                </div>
            </form>
        </div>
    );
}
