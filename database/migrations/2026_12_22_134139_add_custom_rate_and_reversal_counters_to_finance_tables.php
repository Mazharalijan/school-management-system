<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `has_custom_rate` marks fee profiles whose monthly fee was set by hand; every other
     * profile follows its class fee structure live. Existing profiles start as following the
     * class, because their stored base was only a snapshot taken at promotion or seeding.
     *
     * `reversal_count` lets a re-collected fine or paper fee get a new receipt number
     * instead of repeating the number of the reversed collection.
     */
    public function up(): void
    {
        Schema::table('student_fee_profiles', function (Blueprint $table) {
            $table->boolean('has_custom_rate')->default(false)->after('base_monthly_fee');
        });

        Schema::table('student_fines', function (Blueprint $table) {
            $table->unsignedSmallInteger('reversal_count')->default(0);
        });

        Schema::table('exam_paper_fees', function (Blueprint $table) {
            $table->unsignedSmallInteger('reversal_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('exam_paper_fees', function (Blueprint $table) {
            $table->dropColumn('reversal_count');
        });

        Schema::table('student_fines', function (Blueprint $table) {
            $table->dropColumn('reversal_count');
        });

        Schema::table('student_fee_profiles', function (Blueprint $table) {
            $table->dropColumn('has_custom_rate');
        });
    }
};
