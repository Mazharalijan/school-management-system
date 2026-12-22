import React, { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/components/Modal';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Badge } from '@/components/ui/badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import ProfileAvatar from '@/components/ProfileAvatar';
import { Lock, Percent, AlertCircle } from 'lucide-react';
import Money from '@/components/Money';

export default function ManageFeeModal({
    isOpen,
    onClose,
    student,
    onSuccess,
}) {
    const [errorMessage, setErrorMessage] = useState('');
    const [context, setContext] = useState(null);
    const [loadingContext, setLoadingContext] = useState(false);

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        student_id: student?.id,
        school_class_id: '',
        session_year: '',
        base_monthly_fee: 0,
        monthly_discount: 0,
        waive_admission_fee: false,
        discount_reason: '',
    });

    // Load the class's real monthly fee and this session's profile from the server
    useEffect(() => {
        if (!isOpen || !student) {
            return;
        }

        let cancelled = false;
        clearErrors();
        setErrorMessage('');
        setLoadingContext(true);

        fetch(route('fees.student-profile.context', student.id), { headers: { Accept: 'application/json' } })
            .then((res) => (res.ok ? res.json() : Promise.reject(new Error('Could not load fee details.'))))
            .then((ctx) => {
                if (cancelled) return;
                setContext(ctx);
                setData({
                    student_id: student.id,
                    school_class_id: ctx.school_class_id ?? '',
                    session_year: ctx.session_year,
                    base_monthly_fee: Number(
                        ctx.profile?.has_custom_rate ? ctx.profile.base_monthly_fee : (ctx.class_monthly_total ?? 0),
                    ),
                    monthly_discount: Number(ctx.profile?.monthly_discount ?? 0),
                    waive_admission_fee: Boolean(ctx.profile?.waive_admission_fee),
                    discount_reason: ctx.profile?.discount_reason || '',
                });
            })
            .catch((err) => !cancelled && setErrorMessage(err.message))
            .finally(() => !cancelled && setLoadingContext(false));

        return () => {
            cancelled = true;
        };
    }, [isOpen, student?.id]);

    if (!student) return null;

    const isLocked = Boolean(context?.is_locked);
    const sessionYear = context?.session_year || '';
    const classTotal = Number(context?.class_monthly_total || 0);
    const baseFee = Number(data.base_monthly_fee || 0);
    const isCustomRate = context && Math.abs(baseFee - classTotal) > 0.009;
    const calculatedNetFee = Math.max(0, baseFee - parseFloat(data.monthly_discount || 0));
    const isDisabled = isLocked || processing || loadingContext || !context?.school_class_id;

    const handleSubmit = (e) => {
        e.preventDefault();
        if (isDisabled) return;

        setErrorMessage('');

        post(route('fees.student-profile.store'), {
            preserveScroll: true,
            onSuccess: () => {
                if (onSuccess) onSuccess();
                onClose();
            },
            onError: (err) => {
                const message = err.message || Object.values(err)[0] || 'Failed to update fee profile.';
                setErrorMessage(message);
            },
        });
    };

    return (
        <Modal
            isOpen={isOpen}
            onClose={onClose}
            title={
                <div className="flex items-center justify-between w-full pr-6">
                    <span className="text-foreground">Manage Fee Discount</span>
                    <Badge variant="outline" className="font-mono bg-muted text-muted-foreground border-border">
                        Session: {sessionYear || '…'}
                    </Badge>
                </div>
            }
            maxWidth="sm:max-w-lg"
            footer={
                <div className="flex items-center justify-end space-x-2">
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        form="manage-fee-form"
                        disabled={isDisabled}
                        variant="default"
                    >
                        {processing ? 'Saving...' : 'Save Fee Profile'}
                    </Button>
                </div>
            }
        >
            <form id="manage-fee-form" onSubmit={handleSubmit} className="space-y-4">
                {/* PAID LOCKOUT NOTICE */}
                {isLocked && (
                    <Alert className="bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300">
                        <Lock className="h-4 w-4 text-amber-600 dark:text-amber-400 shrink-0" />
                        <AlertDescription className="text-xs font-medium ml-2">
                            Fee profile is locked because an invoice has already been paid for this student in session {sessionYear}.
                        </AlertDescription>
                    </Alert>
                )}

                {/* API OR INERTIA ERROR DISPLAY */}
                {(errorMessage || Object.keys(errors).length > 0) && (
                    <Alert className="bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300">
                        <AlertCircle className="h-4 w-4 text-rose-600 dark:text-rose-400 shrink-0" />
                        <AlertDescription className="text-xs font-medium ml-2">
                            {errorMessage || Object.values(errors)[0]}
                        </AlertDescription>
                    </Alert>
                )}

                {/* STUDENT INFORMATION HEADER */}
                <div className="bg-muted/40 p-3 rounded-xs border border-border flex justify-between items-center text-xs">
                    <div className="flex items-center gap-2.5">
                        <ProfileAvatar
                            src={student.photo_url}
                            name={`${student.first_name} ${student.last_name}`}
                            className="w-9 h-9"
                            iconClassName="w-4 h-4"
                        />
                        <div>
                            <span className="text-muted-foreground block">Student Name</span>
                            <span className="font-bold text-foreground">
                                {student.first_name} {student.last_name}
                            </span>
                        </div>
                    </div>
                    <div className="text-right">
                        <span className="text-muted-foreground block">Class & Section</span>
                        <span className="font-semibold text-foreground">
                            {student.current_enrollment?.school_class?.name || 'N/A'}
                        </span>
                    </div>
                </div>

                {context && !context.school_class_id && (
                    <p className="text-xs text-destructive">This student has no current class enrollment, so a fee profile can't be set.</p>
                )}

                {/* CLASS STANDARD FEE VS STUDENT RATE */}
                <div className="grid grid-cols-2 gap-3">
                    <div className="p-3 bg-muted/40 border border-border rounded-sm">
                        <Label className="text-muted-foreground text-[11px] uppercase font-semibold">
                            Class Standard Monthly Fee
                        </Label>
                        <p className="text-lg font-bold text-foreground mt-0.5">
                            <Money value={classTotal} decimals={0} />
                        </p>
                        {(context?.class_fee_lines || []).map((line) => (
                            <p key={line.title} className="text-[11px] text-muted-foreground flex justify-between">
                                <span>{line.title}</span>
                                <Money value={line.amount} decimals={0} />
                            </p>
                        ))}
                        {context && classTotal === 0 && (
                            <p className="text-[11px] text-warning">No fee structure set for this class in {sessionYear}.</p>
                        )}
                    </div>

                    <div className="p-3 bg-emerald-50/50 dark:bg-emerald-950/30 border border-emerald-100 dark:border-emerald-900/50 rounded-sm">
                        <Label className="text-emerald-700 dark:text-emerald-400 text-[11px] uppercase font-semibold">
                            Net Monthly Payable
                        </Label>
                        <p className="text-lg font-bold text-emerald-800 dark:text-emerald-300 mt-0.5">
                            <Money value={calculatedNetFee} decimals={0} />
                        </p>
                    </div>
                </div>

                {/* STUDENT MONTHLY FEE (defaults to the class standard) */}
                <div className="space-y-1.5">
                    <Label htmlFor="base_monthly_fee" className="text-xs font-semibold text-foreground">
                        Student Monthly Fee (before discount)
                    </Label>
                    <Input
                        id="base_monthly_fee"
                        type="number"
                        min="0"
                        step="0.01"
                        disabled={isDisabled}
                        value={data.base_monthly_fee}
                        onChange={(e) => setData('base_monthly_fee', e.target.value)}
                        className="text-sm font-semibold"
                    />
                    {!isCustomRate && (
                        <p className="text-[11px] text-muted-foreground">
                            Follows the class fee structure, so later changes to the class fees apply automatically.
                        </p>
                    )}
                    {isCustomRate && (
                        <p className="text-[11px] text-warning flex items-center justify-between gap-2">
                            <span>Differs from the class standard, so invoices bill one custom-rate line.</span>
                            <button
                                type="button"
                                className="underline shrink-0"
                                disabled={isDisabled}
                                onClick={() => setData('base_monthly_fee', classTotal)}
                            >
                                Use class standard
                            </button>
                        </p>
                    )}
                    {errors.base_monthly_fee && (
                        <p className="text-xs text-destructive">{errors.base_monthly_fee}</p>
                    )}
                </div>

                {/* DISCOUNT INPUT */}
                <div className="space-y-1.5">
                    <Label htmlFor="monthly_discount" className="text-xs font-semibold text-foreground">
                        Monthly Discount / Concession
                    </Label>
                    <div className="relative">
                        <Input
                            id="monthly_discount"
                            type="number"
                            min="0"
                            max={baseFee}
                            disabled={isDisabled}
                            value={data.monthly_discount}
                            onChange={(e) => setData('monthly_discount', e.target.value)}
                            className="pl-8 text-sm font-semibold"
                            placeholder="0"
                        />
                        <Percent className="h-4 w-4 absolute left-2.5 top-2.5 text-muted-foreground" />
                    </div>
                    {errors.monthly_discount && (
                        <p className="text-xs text-red-500">{errors.monthly_discount}</p>
                    )}
                </div>

                {/* ADMISSION FEE WAIVER */}
                <div className="flex items-start space-x-3 pt-2 border-t border-border">
                    <Checkbox
                        id="waive_admission_fee"
                        disabled={isDisabled}
                        checked={data.waive_admission_fee}
                        onCheckedChange={(checked) => setData('waive_admission_fee', Boolean(checked))}
                        className="mt-0.5"
                    />
                    <div className="grid gap-1 leading-none">
                        <label htmlFor="waive_admission_fee" className="text-xs font-semibold text-foreground cursor-pointer">
                            Waive Admission Fee Entirely
                        </label>
                        <p className="text-[11px] text-muted-foreground">
                            Exempt this student from paying initial admission/enrollment fees.
                        </p>
                    </div>
                </div>

                {/* CONCESSION REASON */}
                <div className="space-y-1.5 pt-1">
                    <Label htmlFor="discount_reason" className="text-xs font-semibold text-foreground">
                        Concession Reason / Category
                    </Label>
                    <Input
                        id="discount_reason"
                        type="text"
                        disabled={isDisabled}
                        value={data.discount_reason}
                        onChange={(e) => setData('discount_reason', e.target.value)}
                        placeholder="e.g., Principal Concession / Kinship Discount"
                        className="text-xs"
                    />
                    {errors.discount_reason && (
                        <p className="text-xs text-red-500">{errors.discount_reason}</p>
                    )}
                </div>
            </form>
        </Modal>
    );
}