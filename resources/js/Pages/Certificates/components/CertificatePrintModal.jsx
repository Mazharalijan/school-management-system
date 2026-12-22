import React, { useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { usePage, router } from '@inertiajs/react';
import { Dialog, DialogCloseButton, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Printer, Award, Loader2, XIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

function CertificateCrestIcon({ className }) {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <circle cx="12" cy="8" r="6" />
            <path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11" />
        </svg>
    );
}

const Field = ({ children, className = 'font-sans font-bold' }) => (
    <strong className={cn('text-black', className)}>{children}</strong>
);

/**
 * Body text for each certificate type. Only the leaving certificate states that dues are cleared.
 */
function CertificateBody({
    subType,
    studentName,
    fatherName,
    rollNo,
    admNo,
    classSection,
    sessionYear,
    admDate,
    leavingDate,
    conduct,
    reason,
    remarks,
    achievement,
    lead,
}) {
    const identity = (
        <>
            <Field className="font-sans font-black uppercase underline underline-offset-4">{studentName}</Field>
            , son / daughter of <Field>{fatherName}</Field>, bearing Roll Number{' '}
            <Field className="font-mono font-bold">{rollNo}</Field> and Admission Number{' '}
            <Field className="font-mono font-bold">#{admNo}</Field>
        </>
    );

    const purpose = reason ? (
        <> This certificate is issued on request for the purpose of <strong>{reason}</strong>.</>
    ) : null;

    const conductLine = (
        <>
            {' '}Their conduct and character during this period were found to be{' '}
            <Field className="font-bold uppercase underline underline-offset-2">{conduct}</Field>.
        </>
    );

    const paragraphs = {
        leaving: [
            <>
                This is to certify that {identity}, was a student of this institution from{' '}
                <Field className="font-mono font-bold">{admDate}</Field> to{' '}
                <Field className="font-mono font-bold">{leavingDate}</Field>, last studying in{' '}
                <Field>{classSection}</Field> during the academic session <Field>{sessionYear}</Field>.
            </>,
            <>
                The student has left the institution{reason ? <> on account of <strong>{reason}</strong></> : null}.
                {conductLine} All dues owed to the institution stand cleared as of the date of leaving.
            </>,
        ],
        character: [
            <>
                This is to certify that {identity}, has been a student of this institution in{' '}
                <Field>{classSection}</Field> during the academic session <Field>{sessionYear}</Field>, admitted on{' '}
                <Field className="font-mono font-bold">{admDate}</Field>.
            </>,
            <>
                To the best of our knowledge, the student bears a good moral character.{conductLine}{purpose}
            </>,
        ],
        bonafide: [
            <>
                This is to certify that {identity}, is a bonafide student of this institution, presently enrolled in{' '}
                <Field>{classSection}</Field> for the academic session <Field>{sessionYear}</Field>, since{' '}
                <Field className="font-mono font-bold">{admDate}</Field>.
            </>,
            <>{purpose}</>,
        ],
        merit: [
            <>
                This certificate is proudly awarded to {identity}, of <Field>{classSection}</Field>, in recognition of
                outstanding performance during the academic session <Field>{sessionYear}</Field>.
            </>,
            achievement ? (
                <>
                    Achievement: <Field className="font-bold underline underline-offset-2">{achievement}</Field>.
                </>
            ) : null,
            <>We commend the student's dedication and wish them continued success.</>,
        ],
    };

    return (
        <>
            {(paragraphs[subType] || paragraphs.character).filter(Boolean).map((p, i) => (
                <p key={i} className={i === 0 ? lead : undefined}>{p}</p>
            ))}
            {remarks && <p className="text-center italic text-gray-700">&ldquo;{remarks}&rdquo;</p>}
        </>
    );
}

/**
 * One certificate layout used for the on-screen preview and the printed A4 sheet.
 */
function CertificateSheet({
    variant = 'preview',
    schoolName,
    address,
    registrationNumber,
    certificateTitle,
    documentNumber,
    issueDate,
    copyLabel,
    ...bodyProps
}) {
    const isPrint = variant === 'print';

    return (
        <div
            className={cn(
                'relative w-full overflow-hidden rounded-sm border-8 border-double border-amber-800/80 bg-white font-serif text-black',
                isPrint ? 'flex h-full flex-col justify-between p-10' : 'p-6 shadow-sm sm:p-8'
            )}
        >
            <div className={cn('absolute text-right', isPrint ? 'right-6 top-5' : 'right-5 top-4')}>
                <p className="font-mono text-[10px] text-gray-500">Cert No: {documentNumber}</p>
                {copyLabel && copyLabel !== 'ORIGINAL' && (
                    <p className="mt-0.5 inline-block border border-red-700 px-1.5 font-sans text-[10px] font-bold uppercase tracking-wider text-red-700">
                        {copyLabel}
                    </p>
                )}
            </div>

            <div className={cn('space-y-1 border-b-2 border-amber-900/40 text-center', isPrint ? 'pb-5' : 'pb-4')}>
                <div className="flex items-center justify-center gap-2 font-sans text-xs font-bold uppercase tracking-widest text-amber-900">
                    <CertificateCrestIcon className="h-5 w-5 shrink-0 text-amber-700" />
                    <span>{schoolName}</span>
                </div>
                <h1 className={cn('font-serif font-black uppercase tracking-wider text-amber-950', isPrint ? 'text-3xl' : 'text-xl sm:text-2xl')}>
                    {certificateTitle}
                </h1>
                {(address || registrationNumber) && (
                    <p className="font-sans text-xs italic text-gray-600">
                        {[address, registrationNumber && `Registration #${registrationNumber}`].filter(Boolean).join(' • ')}
                    </p>
                )}
            </div>

            <div className={cn('space-y-4 text-justify font-serif text-sm leading-relaxed text-gray-800', isPrint ? 'my-auto py-6' : 'py-5')}>
                <CertificateBody {...bodyProps} lead={isPrint ? 'text-base' : undefined} />
            </div>

            <div className={cn('grid grid-cols-3 items-end border-t border-gray-300 font-sans text-xs', isPrint ? 'pt-6' : 'mt-2 pt-5')}>
                <div className="text-left">
                    <div className="inline-block space-y-1 text-center">
                        <p className="font-mono text-xs font-bold text-black">{issueDate}</p>
                        <div className={cn('border-t-2 border-black pt-1', isPrint ? 'w-36' : 'w-32')}>
                            <span className="font-semibold text-gray-700">Date of Issue</span>
                        </div>
                    </div>
                </div>

                <div className="flex justify-center">
                    <div className={cn('flex items-center justify-center rounded-full border-2 border-dashed border-gray-400 text-center font-bold uppercase tracking-widest text-gray-400', isPrint ? 'h-20 w-20 text-[10px]' : 'h-16 w-16 text-[9px]')}>
                        Official
                        <br />
                        Seal
                    </div>
                </div>

                <div className={cn('flex justify-end text-center', isPrint ? 'gap-8' : 'gap-6')}>
                    <div className="space-y-1">
                        <div className={cn('border-b-2 border-black', isPrint ? 'h-7 w-28' : 'h-6 w-24')} />
                        <span className="block font-semibold text-gray-700">Class Incharge</span>
                    </div>
                    <div className="space-y-1">
                        <div className={cn('border-b-2 border-black', isPrint ? 'h-7 w-32' : 'h-6 w-28')} />
                        <span className="block font-bold text-black">Principal / Head</span>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function CertificatePrintModal({
    isOpen,
    onClose,
    student,
    certificate = null,
    onCertificateSaved = () => { },
}) {
    const { props } = usePage();
    const settings = props.system_settings || {};

    const [subType, setSubType] = useState(certificate?.sub_type || 'character');
    const [issueDate, setIssueDate] = useState(
        certificate?.issue_date || new Date().toISOString().split('T')[0]
    );
    const [conduct, setConduct] = useState(certificate?.metadata?.conduct || 'Exemplary');
    const [reason, setReason] = useState(
        certificate?.metadata?.reason || 'Completion of Academic Session'
    );
    const [remarks, setRemarks] = useState(
        certificate?.metadata?.remarks ||
        'Has actively participated in co-curricular activities and bore good moral character.'
    );
    const [achievement, setAchievement] = useState(certificate?.metadata?.achievement || '');
    const [leavingDate, setLeavingDate] = useState(
        certificate?.metadata?.leaving_date || new Date().toISOString().split('T')[0]
    );
    const [isSaving, setIsSaving] = useState(false);
    const [localCert, setLocalCert] = useState(certificate);

    useEffect(() => {
        setLocalCert(certificate);
    }, [certificate]);

    if (!isOpen || !student) return null;

    const studentName =
        student.full_name ||
        `${student.first_name || ''} ${student.last_name || ''}`.trim() ||
        'Student';
    const fatherName = student.guardian_name || 'N/A';
    const rollNo = student.roll_number || student.roll_no || 'N/A';
    const admNo = student.admission_number || 'N/A';
    // Issued certificates keep the class they were issued in, even after promotion or leaving
    const meta = localCert?.metadata || {};
    const className = meta.class_name || student.current_enrollment?.school_class?.name || 'N/A';
    const sectionName = meta.section_name ?? student.current_enrollment?.section?.name ?? '';
    const classSection = `${className}${sectionName ? ` (${sectionName})` : ''}`;
    const admDate = student.admission_date || 'N/A';
    const activeSubType = localCert?.sub_type || subType;

    const currentPrintCount = localCert ? localCert.print_count || 1 : 1;
    const currentCopyLabel = localCert
        ? localCert.copy_label ||
        (currentPrintCount === 1 ? 'ORIGINAL' : `DUPLICATE (Copy #${currentPrintCount})`)
        : 'ORIGINAL';

    const certificateTitles = {
        character: 'Character Certificate',
        leaving: 'School Leaving Certificate (SLC)',
        bonafide: 'Bonafide Student Certificate',
        merit: 'Certificate of Academic Merit',
    };

    const sharedSheetProps = {
        subType: activeSubType,
        schoolName: settings.school_name || 'School',
        address: settings.address || '',
        registrationNumber: settings.registration_number || '',
        sessionYear: meta.session_year || student.current_enrollment?.session_year || settings.current_session_year || '',
        certificateTitle: certificateTitles[activeSubType] || 'Institutional Certificate',
        documentNumber: localCert?.document_number || 'PENDING',
        studentName,
        fatherName,
        rollNo,
        admNo,
        classSection,
        admDate,
        conduct,
        reason,
        remarks,
        achievement,
        leavingDate: meta.leaving_date || leavingDate,
        issueDate,
        copyLabel: localCert ? currentCopyLabel : null,
    };

    const handlePrintAndRecord = async () => {
        setIsSaving(true);
        try {
            if (localCert?.id) {
                const res = await fetch(`/certificates/${localCert.id}/print`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN':
                            document
                                .querySelector('meta[name="csrf-token"]')
                                ?.getAttribute('content') || '',
                    },
                    body: JSON.stringify({
                        printer_type: 'standard',
                        notes: `Reprint copy #${currentPrintCount + 1}`,
                    }),
                });

                if (res.ok) {
                    const data = await res.json();
                    setLocalCert((prev) => ({
                        ...prev,
                        print_count: data.print_count,
                        copy_label: data.copy_label,
                        last_printed_at: data.last_printed_at,
                    }));
                }

                setTimeout(() => window.print(), 300);
            } else {
                router.post(
                    route('certificates.store'),
                    {
                        student_id: student.id,
                        sub_type: subType,
                        issue_date: issueDate,
                        conduct,
                        reason,
                        remarks,
                        achievement: subType === 'merit' ? achievement : null,
                        leaving_date: subType === 'leaving' ? leavingDate : null,
                    },
                    {
                        preserveScroll: true,
                        onSuccess: (page) => {
                            const issued = page?.props?.flash?.issued_certificate;
                            if (!issued) {
                                return;
                            }
                            setLocalCert(issued);
                            onCertificateSaved(issued);
                            setTimeout(() => window.print(), 300);
                        },
                    }
                );
            }
        } catch (err) {
            console.error('Print recording failed:', err);
            window.print();
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <>
            <style>{`
                #certificate-print-portal {
                    display: none;
                }

                @media print {
                    @page {
                        size: A4 landscape;
                        margin: 0;
                    }

                    html, body {
                        width: 297mm !important;
                        height: 210mm !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: #ffffff !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                        color-adjust: exact !important;
                    }

                    body > *:not(#certificate-print-portal) {
                        display: none !important;
                    }

                    #certificate-print-portal {
                        display: flex !important;
                        align-items: center !important;
                        justify-content: center !important;
                        width: 297mm !important;
                        height: 210mm !important;
                        padding: 8mm !important;
                        box-sizing: border-box !important;
                        background: #ffffff !important;
                    }
                }
            `}</style>

            <Dialog open={isOpen} onOpenChange={onClose}>
                <DialogContent className="max-h-[92vh] max-w-5xl overflow-y-auto border-border bg-card p-4 text-card-foreground sm:max-w-5xl sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4">
                        <DialogHeader className="p-0">
                            <DialogTitle className="flex items-center gap-2 text-base font-bold">
                                <Award className="h-4 w-4 text-primary" />
                                Official Certificate Generator &amp; Printout
                            </DialogTitle>
                        </DialogHeader>

                        <div className="flex items-center gap-2">
                            {localCert && (
                                <Badge
                                    variant="outline"
                                    className={cn(
                                        'px-2.5 py-1 font-mono text-xs font-bold',
                                        currentPrintCount === 1
                                            ? 'border-emerald-300 bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                                            : 'border-amber-300 bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'
                                    )}
                                >
                                    {currentCopyLabel} (Print #{currentPrintCount})
                                </Badge>
                            )}

                            <Button
                                onClick={handlePrintAndRecord}
                                disabled={isSaving}
                                className="h-8 gap-1.5 px-3 text-xs font-bold shadow-sm hover:cursor-pointer hover:bg-primary hover:text-primary-foreground"
                            >
                                {isSaving && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                                {!isSaving && <Printer className="h-3.5 w-3.5" />}
                                {localCert ? 'Print Copy' : 'Generate & Print'}
                            </Button>
                            <DialogCloseButton onClick={() => onClose()}>
                                <XIcon />
                                <span className="sr-only">Close</span>
                            </DialogCloseButton>
                        </div>
                    </div>

                    {!localCert && (
                        <div className="space-y-3 rounded-xs border border-border bg-muted/40 p-3.5 text-xs">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        Certificate Type
                                    </label>
                                    <select
                                        value={subType}
                                        onChange={(e) => setSubType(e.target.value)}
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    >
                                        <option value="character">Character Certificate</option>
                                        <option value="leaving">School Leaving Certificate (SLC)</option>
                                        <option value="bonafide">Bonafide Student Certificate</option>
                                        <option value="merit">Certificate of Academic Merit</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        Issue Date
                                    </label>
                                    <input
                                        type="date"
                                        value={issueDate}
                                        onChange={(e) => setIssueDate(e.target.value)}
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        General Conduct
                                    </label>
                                    <input
                                        type="text"
                                        value={conduct}
                                        onChange={(e) => setConduct(e.target.value)}
                                        placeholder="e.g. Exemplary, Very Good"
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        Reason / Purpose
                                    </label>
                                    <input
                                        type="text"
                                        value={reason}
                                        onChange={(e) => setReason(e.target.value)}
                                        placeholder="e.g. Higher studies, Personal reasons"
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        Special Remarks / Honors
                                    </label>
                                    <input
                                        type="text"
                                        value={remarks}
                                        onChange={(e) => setRemarks(e.target.value)}
                                        placeholder="Custom commendation or remarks"
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    />
                                </div>
                            </div>

                            {subType === 'merit' && (
                                <div>
                                    <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                        Achievement
                                    </label>
                                    <input
                                        type="text"
                                        value={achievement}
                                        onChange={(e) => setAchievement(e.target.value)}
                                        placeholder="e.g. First position in Annual Examination 2026"
                                        className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                    />
                                </div>
                            )}

                            {subType === 'leaving' && (
                                <div className="grid grid-cols-1 items-end gap-3 sm:grid-cols-2">
                                    <div>
                                        <label className="mb-1 block text-[10px] font-bold uppercase text-muted-foreground">
                                            Date of Leaving
                                        </label>
                                        <input
                                            type="date"
                                            value={leavingDate}
                                            onChange={(e) => setLeavingDate(e.target.value)}
                                            className="w-full rounded-xs border border-input bg-background px-2.5 py-1.5 text-xs text-foreground"
                                        />
                                    </div>
                                    <p className="text-[11px] text-warning">
                                        Issuing this marks the student inactive, so they are no longer billed or promoted.
                                    </p>
                                </div>
                            )}
                        </div>
                    )}

                    <div className="mt-3">
                        <CertificateSheet {...sharedSheetProps} />
                    </div>
                </DialogContent>
            </Dialog>

            {typeof document !== 'undefined' &&
                createPortal(
                    <div id="certificate-print-portal">
                        <CertificateSheet variant="print" {...sharedSheetProps} />
                    </div>,
                    document.body
                )}
        </>
    );
}