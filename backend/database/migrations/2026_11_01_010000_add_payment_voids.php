<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_payments', function (Blueprint $t): void {
            $t->timestamp('voided_at')->nullable();
            $t->date('void_date')->nullable();
            $t->string('void_reason', 500)->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', function (Blueprint $t): void {
            $t->dropForeign(['voided_by']);
            $t->dropColumn(['voided_at', 'void_date', 'void_reason', 'voided_by']);
        });
    }
};
