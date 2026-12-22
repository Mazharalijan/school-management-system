<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns needed to void payments, cancel invoices, reverse salary settlements,
     * write off unrecovered advances and link inventory purchases to expenses.
     */
    public function up(): void
    {
        Schema::table('fee_payments', function (Blueprint $table) {
            $table->softDeletes();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
        });

        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
        });

        Schema::table('staff_salary_settlements', function (Blueprint $table) {
            $table->string('payment_method', 30)->default('cash')->change();
            $table->date('last_working_date')->nullable();
            $table->softDeletes();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
        });

        Schema::table('staff_salary_advances', function (Blueprint $table) {
            $table->string('payment_method', 30)->default('cash');
            $table->decimal('written_off_amount', 10, 2)->default(0);
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->foreignId('expense_id')->nullable()->constrained('expenses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_id');
        });

        Schema::table('staff_salary_advances', function (Blueprint $table) {
            $table->dropColumn(['payment_method', 'written_off_amount']);
        });

        Schema::table('staff_salary_settlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['last_working_date', 'deleted_at', 'void_reason']);
        });

        Schema::table('fee_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn('cancel_reason');
        });

        Schema::table('fee_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['deleted_at', 'void_reason']);
        });
    }
};
