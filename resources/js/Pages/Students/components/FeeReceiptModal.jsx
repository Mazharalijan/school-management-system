import React, { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import ProfileAvatar from '@/components/ProfileAvatar';
import { Printer, FileText, Receipt, CheckCircle2 } from 'lucide-react';
import { cn } from '@/lib/utils';
import PrintableArea from '@/components/print/PrintableArea';

const STATUS_COLORS = {
    paid:            'bg-emerald-100 text-emerald-800',
    partially_paid:  'bg-amber-100 text-amber-800',
    unpaid:          'bg-red-100 text-red-800',
    overdue:         'bg-red-200 text-red-900',
};

const METHOD_LABELS = {
    cash:          'Cash',
    bank_transfer: 'Bank Transfer',
    cheque:        'Cheque',
    online:        'Online Payment',
};

export default function FeeReceiptModal({ isOpen, onClose, receipt }) {
    const { props } = usePage();
    const settings   = props.system_settings || {};
    const currency   = settings.currency_symbol || 'Rs.';
    const schoolLogo = settings.logo_url || (settings.logo_path ? `/storage/${settings.logo_path}` : '/storage/settings/school_logo.png');

    const [printerType, setPrinterType] = useState('standard');

    if (!receipt) return null;

    const {
        receipt_no, payment_date, payment_method, transaction_reference,
        note, amount_paid, total_remaining_due, received_by,
        allocations = [], session_invoices = [], student = {},
    } = receipt;

    const studentName = student.full_name || `${student.first_name || ''} ${student.last_name || ''}`.trim();
    const rollNo      = student.roll_number || student.admission_number || 'N/A';

    const fmt = (val) => Number(val || 0).toLocaleString('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const handlePrint = () => window.print();

    // ── Shared school header (used in both print layouts) ──────────────────────
    const SchoolHeader = ({ mini = false }) => (
        <div className={cn('text-center', mini ? 'pb-2 border-b border-dashed border-gray-400' : 'pb-4 border-b border-gray-200')}>
            {schoolLogo && (
                <img
                    src={schoolLogo}
                    alt="School Logo"
                    className={cn('mx-auto object-contain', mini ? 'h-10 mb-1' : 'h-16 mb-2')}
                    onError={(e) => { e.currentTarget.style.display = 'none'; }}
                />
            )}
            <h2 className={cn('font-black uppercase tracking-wide', mini ? 'text-xs' : 'text-lg')}>
                {settings.school_name || 'School Management System'}
            </h2>
            {settings.school_tagline && (
                <p className={cn('text-gray-500 italic', mini ? 'text-[9px]' : 'text-xs')}>{settings.school_tagline}</p>
            )}
            {settings.address && (
                <p className={cn('text-gray-500', mini ? 'text-[9px]' : 'text-xs mt-0.5')}>{settings.address}</p>
            )}
            {settings.phone && (
                <p className={cn('text-gray-500', mini ? 'text-[9px]' : 'text-xs')}>Tel: {settings.phone}</p>
            )}
            <div className={cn('font-bold uppercase tracking-widest bg-gray-100 py-0.5 mt-1', mini ? 'text-[10px]' : 'text-xs mt-2')}>
                FEE PAYMENT RECEIPT
            </div>
        </div>
    );

    // ── MINI POS 80mm ──────────────────────────────────────────────────────────
    const MiniReceipt = () => (
        <div
            id="printable-fee-receipt-mini"
            className="w-[80mm] max-w-[80mm] p-3 bg-white text-black font-mono text-[11px] leading-tight border border-gray-300 shadow-sm print:border-none print:shadow-none print:p-0 print:m-0"
            style={{ width: '80mm' }}
        >
            <SchoolHeader mini />

            {/* Receipt Meta */}
            <div className="py-2 border-b border-dashed border-gray-400 space-y-0.5 text-[10px]">
                <div className="flex justify-between">
                    <span>Receipt #:</span>
                    <strong>{receipt_no}</strong>
                </div>
                <div className="flex justify-between">
                    <span>Date:</span>
                    <span>{payment_date}</span>
                </div>
                <div className="flex justify-between">
                    <span>Method:</span>
                    <span>{METHOD_LABELS[payment_method] || payment_method}</span>
                </div>
                {transaction_reference && (
                    <div className="flex justify-between">
                        <span>Ref/Cheque:</span>
                        <span>{transaction_reference}</span>
                    </div>
                )}
            </div>

            {/* Student */}
            <div className="py-2 border-b border-dashed border-gray-400 space-y-0.5 text-[10px]">
                <div className="flex justify-between">
                    <span>Student:</span>
                    <strong className="truncate max-w-[140px]">{studentName}</strong>
                </div>
                <div className="flex justify-between">
                    <span>Roll No:</span>
                    <span>{rollNo}</span>
                </div>
                {student.class_name && (
                    <div className="flex justify-between">
                        <span>Class:</span>
                        <span>{student.class_name}{student.section_name ? ` (${student.section_name})` : ''}</span>
                    </div>
                )}
                {student.father_name && (
                    <div className="flex justify-between">
                        <span>Father:</span>
                        <span className="truncate max-w-[130px]">{student.father_name}</span>
                    </div>
                )}
            </div>

            {/* Payment Allocations */}
            <div className="py-2 border-b border-dashed border-gray-400 text-[10px]">
                <div className="flex justify-between font-bold pb-1 border-b border-dotted border-gray-300">
                    <span>Month</span>
                    <span>Paid</span>
                </div>
                {allocations.map((alloc, i) => (
                    <div key={i} className="flex justify-between py-0.5">
                        <span>{alloc.month} {alloc.session_year}</span>
                        <span className="font-semibold">{currency} {fmt(alloc.amount_allocated)}</span>
                    </div>
                ))}
            </div>

            {/* Totals */}
            <div className="py-2 border-b border-dashed border-gray-400 space-y-1 text-[10px]">
                <div className="flex justify-between font-extrabold text-[12px]">
                    <span>Amount Paid:</span>
                    <span>{currency} {fmt(amount_paid)}</span>
                </div>
                <div className="flex justify-between">
                    <span>Remaining Balance:</span>
                    <span className="font-bold">{currency} {fmt(total_remaining_due)}</span>
                </div>
                <div className="text-center pt-1">
                    {Number(total_remaining_due) <= 0
                        ? <span className="inline-block px-2 py-0.5 text-[9px] font-bold uppercase border border-black">ALL CLEAR ✓</span>
                        : <span className="inline-block px-2 py-0.5 text-[9px] font-bold uppercase border border-black">BALANCE DUE</span>
                    }
                </div>
            </div>

            {/* Footer */}
            <div className="pt-3 text-center space-y-2 text-[9px]">
                <div className="flex justify-between items-end pt-3 px-1">
                    <div className="border-t border-black w-20 text-center pt-0.5">Parent Sig</div>
                    <div className="border-t border-black w-20 text-center pt-0.5">Cashier Sig</div>
                </div>
                <p className="text-[8px] text-gray-500 italic">
                    {settings.receipt_footer_note || 'Fees once paid are non-refundable. Keep this receipt.'}
                </p>
                <p className="text-[8px] text-gray-400">Printed: {new Date().toLocaleString()}</p>
            </div>
        </div>
    );

    // ── STANDARD A4 ───────────────────────────────────────────────────────────
    const StandardReceipt = () => (
        <div
            id="printable-fee-receipt-standard"
            className="w-full bg-white text-black p-6 space-y-5 print:p-6 print:border-none print:shadow-none"
        >
            {/* Header */}
            <div className="flex items-start justify-between border-b border-gray-200 pb-5">
                <div className="flex items-center gap-4">
                    {schoolLogo && (
                        <img
                            src={schoolLogo}
                            alt="School Logo"
                            className="h-16 w-16 object-contain"
                            onError={(e) => { e.currentTarget.style.display = 'none'; }}
                        />
                    )}
                    <div>
                        <h2 className="text-xl font-black uppercase tracking-wide">
                            {settings.school_name || 'School Management System'}
                        </h2>
                        {settings.school_tagline && (
                            <p className="text-xs text-gray-500 italic">{settings.school_tagline}</p>
                        )}
                        <p className="text-xs text-gray-500 mt-0.5">
                            {[settings.address, settings.phone && `Tel: ${settings.phone}`, settings.email].filter(Boolean).join(' • ')}
                        </p>
                    </div>
                </div>
                <div className="text-right space-y-1">
                    <div className="inline-block bg-gray-100 border border-gray-200 px-3 py-1 rounded">
                        <span className="text-[10px] font-semibold uppercase text-gray-500 block">Receipt No.</span>
                        <span className="text-lg font-black font-mono">{receipt_no}</span>
                    </div>
                    <p className="text-xs text-gray-500">Date: <strong>{payment_date}</strong></p>
                    <p className="text-xs text-gray-500">Method: <strong>{METHOD_LABELS[payment_method] || payment_method}</strong></p>
                    {transaction_reference && (
                        <p className="text-xs text-gray-500">Ref: <strong>{transaction_reference}</strong></p>
                    )}
                </div>
            </div>

            {/* Student Info */}
            <div className="bg-gray-50 border border-gray-200 rounded p-4">
                <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
                    <div>
                        <span className="text-gray-500 font-medium text-[11px] uppercase block">Student Name</span>
                        <strong className="text-sm">{studentName}</strong>
                        {student.father_name && <span className="block text-[11px] text-gray-500">S/O {student.father_name}</span>}
                    </div>
                    <div>
                        <span className="text-gray-500 font-medium text-[11px] uppercase block">Roll / Admission No.</span>
                        <strong>{rollNo}</strong>
                    </div>
                    <div>
                        <span className="text-gray-500 font-medium text-[11px] uppercase block">Class & Section</span>
                        <strong>
                            {student.class_name || 'N/A'}
                            {student.section_name ? ` (${student.section_name})` : ''}
                        </strong>
                    </div>
                    <div>
                        <span className="text-gray-500 font-medium text-[11px] uppercase block">Collected By</span>
                        <strong>{received_by}</strong>
                    </div>
                </div>
            </div>

            {/* Payment Allocation Table */}
            <div>
                <h3 className="text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                    This Payment — Allocation Breakdown
                </h3>
                <table className="w-full text-left text-xs border border-gray-200">
                    <thead className="bg-gray-100">
                        <tr className="text-gray-600 font-semibold uppercase text-[11px]">
                            <th className="px-3 py-2">Invoice #</th>
                            <th className="px-3 py-2">Month</th>
                            <th className="px-3 py-2 text-right">Invoice Total</th>
                            <th className="px-3 py-2 text-right">Amount Applied</th>
                            <th className="px-3 py-2 text-right">Remaining Due</th>
                            <th className="px-3 py-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {allocations.length === 0 ? (
                            <tr>
                                <td colSpan={6} className="px-3 py-3 text-center text-gray-400">No allocations recorded.</td>
                            </tr>
                        ) : allocations.map((alloc, i) => (
                            <tr key={i} className="hover:bg-gray-50">
                                <td className="px-3 py-2 font-mono text-[11px] text-gray-500">{alloc.invoice_no}</td>
                                <td className="px-3 py-2 font-medium">{alloc.month} {alloc.session_year}</td>
                                <td className="px-3 py-2 text-right font-mono">{currency} {fmt(alloc.total_amount)}</td>
                                <td className="px-3 py-2 text-right font-bold text-emerald-700">{currency} {fmt(alloc.amount_allocated)}</td>
                                <td className="px-3 py-2 text-right font-mono text-red-600">{currency} {fmt(alloc.due_amount)}</td>
                                <td className="px-3 py-2 text-center">
                                    <span className={cn('px-2 py-0.5 rounded-full text-[10px] font-semibold', STATUS_COLORS[alloc.status] || 'bg-gray-100 text-gray-600')}>
                                        {alloc.status?.replace('_', ' ')}
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {/* Session Invoice History */}
            {session_invoices.length > 0 && (
                <div>
                    <h3 className="text-xs font-bold uppercase tracking-wider text-gray-600 mb-2">
                        Current Session Fee History ({session_invoices[0]?.session_year})
                    </h3>
                    <table className="w-full text-left text-xs border border-gray-200">
                        <thead className="bg-gray-100">
                            <tr className="text-gray-600 font-semibold uppercase text-[11px]">
                                <th className="px-3 py-2">Month</th>
                                <th className="px-3 py-2 text-right">Total Fee</th>
                                <th className="px-3 py-2 text-right">Paid</th>
                                <th className="px-3 py-2 text-right">Balance</th>
                                <th className="px-3 py-2 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {session_invoices.map((inv, i) => (
                                <tr key={i} className={cn('hover:bg-gray-50', inv.status === 'paid' && 'bg-emerald-50/40')}>
                                    <td className="px-3 py-2 font-medium">{inv.month} {inv.session_year}</td>
                                    <td className="px-3 py-2 text-right font-mono">{currency} {fmt(inv.total_amount)}</td>
                                    <td className="px-3 py-2 text-right font-mono text-emerald-700">{currency} {fmt(inv.paid_amount)}</td>
                                    <td className="px-3 py-2 text-right font-mono text-red-600">{currency} {fmt(inv.due_amount)}</td>
                                    <td className="px-3 py-2 text-center">
                                        <span className={cn('px-2 py-0.5 rounded-full text-[10px] font-semibold', STATUS_COLORS[inv.status] || 'bg-gray-100 text-gray-600')}>
                                            {inv.status?.replace('_', ' ')}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t-2 border-gray-300 bg-gray-50">
                            <tr className="font-bold text-xs">
                                <td className="px-3 py-2">Total</td>
                                <td className="px-3 py-2 text-right">{currency} {fmt(session_invoices.reduce((s, i) => s + Number(i.total_amount), 0))}</td>
                                <td className="px-3 py-2 text-right text-emerald-700">{currency} {fmt(session_invoices.reduce((s, i) => s + Number(i.paid_amount), 0))}</td>
                                <td className="px-3 py-2 text-right text-red-600">{currency} {fmt(session_invoices.reduce((s, i) => s + Number(i.due_amount), 0))}</td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
            )}

            {/* Financial Summary + Signatures */}
            <div className="grid grid-cols-2 gap-6 border-t border-gray-200 pt-5">
                {/* Summary */}
                <div className="space-y-2 text-xs">
                    <div className="flex justify-between border-b border-gray-100 pb-1">
                        <span className="text-gray-600">Total Amount Paid (This Transaction):</span>
                        <span className="font-bold font-mono text-emerald-700">{currency} {fmt(amount_paid)}</span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-gray-600">Overall Remaining Balance:</span>
                        <span className={cn('font-bold font-mono', Number(total_remaining_due) > 0 ? 'text-red-600' : 'text-emerald-600')}>
                            {currency} {fmt(total_remaining_due)}
                        </span>
                    </div>
                    {Number(total_remaining_due) <= 0 && (
                        <div className="flex items-center gap-1.5 mt-1 text-emerald-700 font-semibold">
                            <CheckCircle2 className="w-4 h-4" />
                            <span>All fees are fully cleared!</span>
                        </div>
                    )}
                    {note && (
                        <div className="text-gray-500 mt-2 italic text-[11px]">Note: {note}</div>
                    )}
                </div>

                {/* Signatures */}
                <div className="flex justify-end gap-12 text-center text-xs text-gray-600">
                    <div className="space-y-1">
                        <div className="w-28 border-b border-gray-400 h-10" />
                        <span>Parent / Guardian</span>
                    </div>
                    <div className="space-y-1">
                        <div className="w-28 border-b border-gray-400 h-10" />
                        <span>Accountant / Cashier</span>
                    </div>
                </div>
            </div>

            {/* Footer note */}
            <div className="border-t border-gray-200 pt-3 text-center">
                <p className="text-[11px] text-gray-500 italic">
                    {settings.receipt_footer_note || 'Fees once paid are non-refundable. Please retain this receipt for your records.'}
                </p>
                <p className="text-[10px] text-gray-400 mt-0.5">Printed: {new Date().toLocaleString()}</p>
            </div>
        </div>
    );

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="sm:max-w-4xl max-h-[92vh] overflow-y-auto p-4 sm:p-6 print:p-0 print:border-none print:shadow-none print:max-w-none print:max-h-none print:overflow-visible">

                {/* Toolbar — hidden on print */}
                <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-border print:hidden">
                    <DialogHeader className="p-0">
                        <DialogTitle className="text-base font-bold flex items-center gap-2">
                            <Printer className="w-4 h-4 text-primary" />
                            Fee Payment Receipt — {receipt_no}
                        </DialogTitle>
                    </DialogHeader>

                    <div className="flex flex-wrap items-center gap-2">
                        {/* Printer type toggle */}
                        <div className="flex items-center rounded-xs border border-border bg-muted/50 p-0.5 text-xs">
                            <span className="text-[11px] font-semibold text-muted-foreground px-2">Printer:</span>
                            <button
                                type="button"
                                onClick={() => setPrinterType('standard')}
                                className={cn(
                                    'px-2.5 py-1 font-semibold rounded-xs transition-colors flex items-center gap-1',
                                    printerType === 'standard'
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <FileText className="w-3.5 h-3.5" />
                                Standard (A4)
                            </button>
                            <button
                                type="button"
                                onClick={() => setPrinterType('mini')}
                                className={cn(
                                    'px-2.5 py-1 font-semibold rounded-xs transition-colors flex items-center gap-1',
                                    printerType === 'mini'
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Receipt className="w-3.5 h-3.5" />
                                Mini POS (80mm)
                            </button>
                        </div>

                        <Button
                            variant="outline"
                            onClick={handlePrint}
                            className="h-8 px-3 text-xs font-semibold gap-1.5 shadow-xs whitespace-nowrap"
                        >
                            <Printer className="w-3.5 h-3.5" />
                            Print Now
                        </Button>
                    </div>
                </div>

                {/* Preview */}
                <PrintableArea className="mt-4 flex justify-center" page={printerType === 'mini' ? '80mm 297mm' : 'A4 portrait'} margin={printerType === 'mini' ? '3mm' : '10mm'}>
                    {printerType === 'mini' ? <MiniReceipt /> : <StandardReceipt />}
                </PrintableArea>
            </DialogContent>
        </Dialog>
    );
}
