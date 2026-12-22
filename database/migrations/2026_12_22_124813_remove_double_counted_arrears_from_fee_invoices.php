<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Older invoices added `previous_arrears` into their own total even though the earlier
     * invoices still carried that balance, so outstanding amounts were counted twice.
     * Remove the arrears from those totals and recompute due amount and status.
     * Also settle fines bundled into invoices that are already fully paid.
     */
    public function up(): void
    {
        $overpaid = [];

        DB::table('fee_invoices')
            ->where('previous_arrears', '>', 0)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->each(function (object $invoice) use (&$overpaid) {
                $ownCharges = round((float) $invoice->subtotal - (float) $invoice->discount + (float) $invoice->fine, 2);
                $bakedTotal = round($ownCharges + (float) $invoice->previous_arrears, 2);

                // Only repair invoices whose total really includes the arrears
                if (abs((float) $invoice->total_amount - $bakedTotal) > 0.01) {
                    return;
                }

                $newTotal = max(0, $ownCharges);
                $paid = (float) $invoice->paid_amount;
                $due = round(max(0, $newTotal - $paid), 2);

                if ($paid - $newTotal > 0.01) {
                    $overpaid[] = $invoice->invoice_no;
                }

                DB::table('fee_invoices')->where('id', $invoice->id)->update([
                    'total_amount' => $newTotal,
                    'due_amount' => $due,
                    'status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partially_paid' : 'unpaid'),
                ]);
            });

        if ($overpaid !== []) {
            Log::warning('Fee invoices paid more than their own charges after removing double-counted arrears; review for refunds or credit.', [
                'invoices' => $overpaid,
            ]);
        }

        $paidInvoiceIds = DB::table('fee_invoices')->where('status', 'paid')->pluck('id');

        DB::table('student_fines')
            ->where('status', 'invoiced')
            ->whereIn('fee_invoice_id', $paidInvoiceIds)
            ->update([
                'status' => 'paid',
                'paid_amount' => DB::raw('amount'),
                'updated_at' => now(),
            ]);
    }

    /**
     * The repaired totals are the correct figures; restoring the double count is not supported.
     */
    public function down(): void
    {
        //
    }
};
