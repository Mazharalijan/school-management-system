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

function CertificateModalPreview({
    schoolName,
    address,
    registrationNumber,
    sessionYear,
    certificateTitle,
    documentNumber,
    studentName,
    fatherName,
    rollNo,
    admNo,
    classSection,
    admDate,
    conduct,
    reason,
    remarks,
    issueDate,
}) {
    return (
        <div className="relative w-full overflow-hidden rounded-sm border-8 border-double border-amber-800/80 bg-white p-6 font-serif text-black shadow-sm sm:p-8">
            <div className="absolute right-5 top-4 text-right">
                <p className="font-mono text-[10px] text-gray-500">
                    Cert No: {documentNumber}
                </p>
            </div>

            <div className="space-y-1 border-b-2 border-amber-900/40 pb-4 text-center">
                <div className="flex items-center justify-center gap-2 font-sans text-xs font-bold uppercase tracking-widest text-amber-900">
                    <CertificateCrestIcon className="h-5 w-5 shrink-0 text-amber-700" />
                    <span>{schoolName}</span>
                </div>
                <h1 className="font-serif text-xl font-black uppercase tracking-wider text-amber-950 sm:text-2xl">
                    {certificateTitle}
                </h1>
                <p className="font-sans text-xs italic text-gray-600">
                    {address} &bull; Registered Institution #{registrationNumber}
                </p>
            </div>

            <div className="space-y-4 py-5 text-justify font-serif text-sm leading-relaxed text-gray-800">
                <p>
                    This is to certify that{' '}
                    <strong className="font-sans font-black uppercase text-black underline underline-offset-4">
                        {studentName}
                    </strong>
                    , son / daughter of{' '}
                    <strong className="font-sans font-bold text-black">{fatherName}</strong>,
                    bearing Roll Number{' '}
                    <strong className="font-mono font-bold text-black">{rollNo}</strong> and
                    Admission Number{' '}
                    <strong className="font-mono font-bold text-black">#{admNo}</strong>, was a
                    bonafide student of this institution in{' '}
                    <strong className="font-sans font-bold text-black">{classSection}</strong>{' '}
                    during the academic session{' '}
                    <strong className="font-sans font-bold text-black">{sessionYear}</strong>.
                </p>

                <p>
                    According to the institutional registers, the date of admission was{' '}
                    <strong className="font-mono font-bold text-black">{admDate}</strong>. During
                    their tenure at the institution, their conduct and behavior have been found to be{' '}
                    <strong className="font-bold uppercase text-black underline underline-offset-2">
                        {conduct}
                    </strong>
                    .
                    {reason && (
                        <span>
                            {' '}
                            The certificate is issued upon formal request for the purpose of{' '}
                            <strong>{reason}</strong>.
                        </span>
                    )}
                </p>

                {remarks && (
                    <p className="text-center italic text-gray-700">&ldquo;{remarks}&rdquo;</p>
                )}

                <p>
                    All institutional library assets, laboratory apparatus, and financial dues stand
                    fully cleared as of this date. We wish them grand success in all future
                    educational pursuits and career endeavors.
                </p>
            </div>

            <div className="mt-2 grid grid-cols-3 items-end border-t border-gray-300 pt-5 font-sans text-xs">
                <div className="text-left">
                    <div className="inline-block space-y-1 text-center">
                        <p className="font-mono text-xs font-bold text-black">{issueDate}</p>
                        <div className="w-32 border-t-2 border-black pt-1">
                            <span className="font-semibold text-gray-700">Date of Issue</span>
                        </div>
                    </div>
                </div>

                <div className="flex justify-center">
                    <div className="flex h-16 w-16 items-center justify-center rounded-full border-2 border-dashed border-gray-400 text-center text-[9px] font-bold uppercase tracking-widest text-gray-400">
                        Official
                        <br />
                        Seal
                    </div>
                </div>

                <div className="flex justify-end gap-6 text-center">
                    <div className="space-y-1">
                        <div className="h-6 w-24 border-b-2 border-black" />
                        <span className="block font-semibold text-gray-700">Class Incharge</span>
                    </div>
                    <div className="space-y-1">
                        <div className="h-6 w-28 border-b-2 border-black" />
                        <span className="block font-bold text-black">Principal / Head</span>
                    </div>
                </div>
            </div>
        </div>
    );
}

function CertificatePrintSheet({
    schoolName,
    address,
    registrationNumber,
    sessionYear,
    certificateTitle,
    documentNumber,
    studentName,
    fatherName,
    rollNo,
    admNo,
    classSection,
    admDate,
    conduct,
    reason,
    remarks,
    issueDate,
}) {
    return (
        <div
            id="printable-certificate"
            className="relative flex h-full w-full flex-col justify-between overflow-hidden rounded-sm border-8 border-double border-amber-800/80 bg-white p-10 font-serif text-black"
        >
            <div className="absolute right-6 top-5 text-right">
                <p className="font-mono text-[10px] text-gray-500">
                    Cert No: {documentNumber}
                </p>
            </div>

            <div className="space-y-1.5 border-b-2 border-amber-900/40 pb-5 text-center">
                <div className="flex items-center justify-center gap-2 font-sans text-xs font-bold uppercase tracking-widest text-amber-900">
                    <CertificateCrestIcon className="h-5 w-5 shrink-0 text-amber-700" />
                    <span>{schoolName}</span>
                </div>
                <h1 className="font-serif text-3xl font-black uppercase tracking-wider text-amber-950">
                    {certificateTitle}
                </h1>
                <p className="font-sans text-xs italic text-gray-600">
                    {address} &bull; Registered Institution #{registrationNumber}
                </p>
            </div>

            <div className="my-auto space-y-5 py-6 text-justify font-serif text-sm leading-relaxed text-gray-800">
                <p className="text-base">
                    This is to certify that{' '}
                    <strong className="font-sans font-black uppercase text-black underline underline-offset-4">
                        {studentName}
                    </strong>
                    , son / daughter of{' '}
                    <strong className="font-sans font-bold text-black">{fatherName}</strong>,
                    bearing Roll Number{' '}
                    <strong className="font-mono font-bold text-black">{rollNo}</strong> and
                    Admission Number{' '}
                    <strong className="font-mono font-bold text-black">#{admNo}</strong>, was a
                    bonafide student of this institution in{' '}
                    <strong className="font-sans font-bold text-black">{classSection}</strong>{' '}
                    during the academic session{' '}
                    <strong className="font-sans font-bold text-black">{sessionYear}</strong>.
                </p>

                <p>
                    According to the institutional registers, the date of admission was{' '}
                    <strong className="font-mono font-bold text-black">{admDate}</strong>. During
                    their tenure at the institution, their conduct and behavior have been found to be{' '}
                    <strong className="font-bold uppercase text-black underline underline-offset-2">
                        {conduct}
                    </strong>
                    .
                    {reason && (
                        <span>
                            {' '}
                            The certificate is issued upon formal request for the purpose of{' '}
                            <strong>{reason}</strong>.
                        </span>
                    )}
                </p>

                {remarks && (
                    <p className="text-center italic text-gray-700">&ldquo;{remarks}&rdquo;</p>
                )}

                <p>
                    All institutional library assets, laboratory apparatus, and financial dues stand
                    fully cleared as of this date. We wish them grand success in all future
                    educational pursuits and career endeavors.
                </p>
            </div>

            <div className="grid grid-cols-3 items-end border-t border-gray-300 pt-6 font-sans text-xs">
                <div className="text-left">
                    <div className="inline-block space-y-1 text-center">
                        <p className="font-mono text-xs font-bold text-black">{issueDate}</p>
                        <div className="w-36 border-t-2 border-black pt-1">
                            <span className="font-semibold text-gray-700">Date of Issue</span>
                        </div>
                    </div>
                </div>

                <div className="flex justify-center">
                    <div className="flex h-20 w-20 items-center justify-center rounded-full border-2 border-dashed border-gray-400 text-center text-[10px] font-bold uppercase tracking-widest text-gray-400">
                        Official
                        <br />
                        Seal
                    </div>
                </div>

                <div className="flex justify-end gap-8 text-center">
                    <div className="space-y-1">
                        <div className="h-7 w-28 border-b-2 border-black" />
                        <span className="block font-semibold text-gray-700">Class Incharge</span>
                    </div>
                    <div className="space-y-1">
                        <div className="h-7 w-32 border-b-2 border-black" />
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
    const [achievement] = useState(certificate?.metadata?.achievement || '');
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
    const className = student.current_enrollment?.school_class?.name || 'Class';
    const sectionName = student.current_enrollment?.section?.name || '';
    const classSection = `${className}${sectionName ? ` (${sectionName})` : ''}`;
    const admDate = student.admission_date || '2026-01-01';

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
        schoolName: settings.school_name || 'Academic Comprehensive School Portal',
        address: settings.address || 'Main Campus',
        registrationNumber: settings.registration_number || 'REG-7861',
        sessionYear: settings.current_session_year || '2026-2027',
        certificateTitle: certificateTitles[subType] || 'Institutional Certificate',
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
        issueDate,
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
                        achievement,
                    },
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            const latest = student.document_prints?.[0] || {
                                print_count: 1,
                                copy_label: 'ORIGINAL',
                                sub_type: subType,
                                issue_date: issueDate,
                            };
                            setLocalCert(latest);
                            onCertificateSaved(latest);
                        },
                    }
                );
            }

            setTimeout(() => {
                window.print();
            }, 300);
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
                        </div>
                    )}

                    <div className="mt-3">
                        <CertificateModalPreview {...sharedSheetProps} />
                    </div>
                </DialogContent>
            </Dialog>

            {typeof document !== 'undefined' &&
                createPortal(
                    <div id="certificate-print-portal">
                        <CertificatePrintSheet {...sharedSheetProps} />
                    </div>,
                    document.body
                )}
        </>
    );
}