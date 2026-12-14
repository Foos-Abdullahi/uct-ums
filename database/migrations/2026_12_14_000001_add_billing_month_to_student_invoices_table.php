<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_invoices', function (Blueprint $table): void {
            $table->date('billing_month')->nullable()->after('semester');
        });

        DB::table('student_invoices')
            ->select(['id', 'due_date', 'issue_date', 'created_at'])
            ->orderBy('id')
            ->chunkById(500, function ($invoices): void {
                foreach ($invoices as $invoice) {
                    $date = $invoice->due_date ?? $invoice->issue_date ?? $invoice->created_at;

                    DB::table('student_invoices')
                        ->where('id', $invoice->id)
                        ->update([
                            'billing_month' => Carbon::parse($date ?? now())->startOfMonth()->toDateString(),
                        ]);
                }
            });

        Schema::table('student_invoices', function (Blueprint $table): void {
            $table->dropUnique('student_invoice_semester_fee_unique');
            $table->unique(
                ['student_id', 'academic_year', 'semester', 'type', 'billing_month'],
                'student_invoice_semester_month_fee_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('student_invoices', function (Blueprint $table): void {
            $table->dropUnique('student_invoice_semester_month_fee_unique');
            $table->dropColumn('billing_month');
            $table->unique(
                ['student_id', 'academic_year', 'semester', 'type'],
                'student_invoice_semester_fee_unique',
            );
        });
    }
};
