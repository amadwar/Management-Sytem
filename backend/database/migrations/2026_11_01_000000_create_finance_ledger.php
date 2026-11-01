<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_periods', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $t->date('closed_through')->nullable();
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();
        });
        Schema::create('finance_accounts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->uuid('public_id')->unique();
            $t->string('code', 30);
            $t->string('name');
            $t->string('type', 20);
            $t->char('currency_code', 3);
            $t->unsignedSmallInteger('currency_precision');
            $t->boolean('is_cash')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'currency_code', 'code']);
        });
        Schema::create('journal_entries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->uuid('public_id')->unique();
            $t->string('number', 40);
            $t->string('kind', 30);
            $t->string('status', 20)->default('draft');
            $t->date('entry_date');
            $t->char('currency_code', 3);
            $t->unsignedSmallInteger('currency_precision');
            $t->string('description', 500);
            $t->string('reference')->nullable();
            $t->uuid('idempotency_key');
            $t->char('request_hash', 64);
            $t->foreignId('sales_document_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $t->foreignId('sales_payment_id')->nullable()->constrained('sales_payments')->restrictOnDelete();
            $t->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'idempotency_key']);
            $t->unique(['tenant_id', 'number']);
            $t->unique(['tenant_id', 'sales_document_id']);
            $t->unique(['tenant_id', 'sales_payment_id']);
            $t->unique(['tenant_id', 'reversal_of_id']);
            $t->index(['tenant_id', 'status', 'entry_date']);
        });
        Schema::create('journal_lines', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->uuid('public_id')->unique();
            $t->foreignId('entry_id')->constrained('journal_entries')->restrictOnDelete();
            $t->foreignId('account_id')->constrained('finance_accounts')->restrictOnDelete();
            $t->decimal('debit', 18, 4)->default(0);
            $t->decimal('credit', 18, 4)->default(0);
            $t->date('reconciled_at')->nullable();
            $t->string('statement_reference')->nullable();
            $t->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'account_id']);
        });
    }

    public function down(): void
    {
        foreach (['journal_lines', 'journal_entries', 'finance_accounts', 'finance_periods'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
