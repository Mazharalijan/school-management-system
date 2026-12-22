import React from 'react';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Printer, X } from 'lucide-react';
import PrintableArea from '@/components/print/PrintableArea';
import DocumentLetterhead from '@/components/print/DocumentLetterhead';
import { useMoney } from '@/lib/format';
import { cn } from '@/lib/utils';

function StatementSection({ title, rows, totalLabel, total, money }) {
    return (
        <div className="print-avoid-break overflow-hidden border border-gray-300">
            <div className="flex justify-between bg-gray-100 px-4 py-2 font-bold uppercase tracking-wider">
                <span>{title}</span>
                <span>Amount</span>
            </div>
            <div className="divide-y divide-gray-200">
                {rows.map((row) => (
                    <div
                        key={row.key}
                        className={cn('flex justify-between px-4', row.sub ? 'py-1 pl-8 text-[11px] text-gray-600' : 'py-2 font-medium')}
                    >
                        <span>{row.label}</span>
                        <span className="font-mono">{money(row.amount)}</span>
                    </div>
                ))}
                <div className="flex justify-between bg-gray-50 px-4 py-2 font-bold">
                    <span>{totalLabel}</span>
                    <span className="font-mono">{money(total)}</span>
                </div>
            </div>
        </div>
    );
}

export default function PrintPnlModal({ isOpen, onClose, summary }) {
    const money = useMoney();

    if (!summary) {
        return null;
    }

    const revenue = summary.revenue || {};
    const expenses = summary.expenses || {};
    const isProfit = summary.net_profit_loss?.is_profit;
    const netAmount = Math.abs(summary.net_profit_loss?.amount || 0);

    const revenueRows = [
        { key: 'fees', label: 'Student Fee Collections', amount: revenue.fee_collections },
        ...(revenue.by_method || []).map((m) => ({
            key: `method-${m.method}`,
            sub: true,
            label: `Via ${String(m.method).replace(/_/g, ' ')} (${m.count} receipts)`,
            amount: m.total,
        })),
        ...(revenue.include_fines_in_financial_flow
            ? [{ key: 'fines', label: `Student Fines Collected (${revenue.fine_collections_count || 0})`, amount: revenue.fine_collections }]
            : []),
        { key: 'paper', label: `Exam Paper Fees (${revenue.exam_paper_fees_count || 0})`, amount: revenue.exam_paper_fees },
    ];

    const expenseRows = [
        { key: 'payroll', label: 'Staff Payroll', amount: expenses.payroll_total },
        { key: 'payroll-net', sub: true, label: 'Net salaries paid', amount: expenses.net_salaries_paid ?? expenses.payroll_total },
        ...(Number(expenses.advances_issued || 0) > 0
            ? [{ key: 'payroll-adv', sub: true, label: 'Salary advances issued', amount: expenses.advances_issued }]
            : []),
        { key: 'operating', label: 'Operating Expenses', amount: expenses.operating_total },
        ...(expenses.by_category || []).map((cat) => ({
            key: `cat-${cat.id}`,
            sub: true,
            label: `${cat.name} (${cat.count} items)`,
            amount: cat.total,
        })),
        { key: 'paper-exp', label: `Exam Paper Expenses (${expenses.exam_paper_expenses_count || 0})`, amount: expenses.exam_paper_expenses },
    ];

    const sheet = (
        <div className="mx-auto w-full max-w-[200mm] space-y-5 bg-white p-6 text-xs text-black print:p-0">
            <DocumentLetterhead
                title="Profit & Loss Statement"
                meta={<p>Period: {summary.period?.formatted_period}</p>}
            />

            <StatementSection
                title="I. Revenue (Inflows)"
                rows={revenueRows}
                totalLabel="Total Revenue (A)"
                total={revenue.total}
                money={money}
            />

            <StatementSection
                title="II. Expenses (Outflows)"
                rows={expenseRows}
                totalLabel="Total Expenses (B)"
                total={expenses.total}
                money={money}
            />


            <div className="print-avoid-break flex items-center justify-between border-2 border-black p-4">
                <div>
                    <span className="block font-bold uppercase tracking-wider">III. Net {isProfit ? 'Profit' : 'Loss'} (A − B)</span>
                    <span>Margin: {summary.net_profit_loss?.margin_percentage}%</span>
                </div>
                <span className="font-mono text-lg font-black">
                    {isProfit ? '' : '- '}
                    {money(netAmount)}
                </span>
            </div>

            <div className="print-avoid-break grid grid-cols-3 gap-8 pt-14 text-center text-[11px]">
                {['Accounts Officer', 'Finance Secretary', 'Principal'].map((role) => (
                    <div key={role} className="border-t border-black pt-1.5 font-bold">
                        {role}
                    </div>
                ))}
            </div>
        </div>
    );

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-h-[92vh] overflow-y-auto border-border bg-card p-0 text-card-foreground sm:max-w-3xl" showCloseButton={false}>
                <DialogHeader className="flex flex-row items-center justify-between border-b border-border p-4">
                    <DialogTitle className="text-sm font-bold text-foreground">Profit &amp; Loss Statement</DialogTitle>
                    <div className="flex items-center gap-2">
                        <Button size="sm" onClick={() => window.print()} className="h-8 gap-1.5 text-xs">
                            <Printer className="h-3.5 w-3.5" /> Print Statement
                        </Button>
                        <Button variant="ghost" size="icon-sm" onClick={onClose}>
                            <X className="h-4 w-4" />
                        </Button>
                    </div>
                </DialogHeader>

                <PrintableArea className="bg-muted/40 p-4" page="A4 portrait" margin="12mm">
                    {sheet}
                </PrintableArea>
            </DialogContent>
        </Dialog>
    );
}
