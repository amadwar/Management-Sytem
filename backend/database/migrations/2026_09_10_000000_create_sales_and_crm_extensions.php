<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_opportunities', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->foreignId('customer_id')->constrained('crm_customers')->cascadeOnDelete();
            $t->string('title');
            $t->string('stage', 30);
            $t->decimal('value', 18, 2)->default(0);
            $t->char('currency_code', 3);
            $t->unsignedSmallInteger('probability')->default(0);
            $t->date('expected_close_date')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'stage']);
        });
        Schema::create('crm_tickets', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->foreignId('customer_id')->constrained('crm_customers')->cascadeOnDelete();
            $t->string('title');
            $t->string('type', 20);
            $t->string('status', 30);
            $t->string('priority', 20);
            $t->text('description');
            $t->text('resolution')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'status']);
        });
        Schema::create('sales_sequences', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);
            $t->unsignedInteger('year');
            $t->unsignedBigInteger('last_number')->default(0);
            $t->unique(['tenant_id', 'kind', 'year']);
        });
        Schema::create('sales_documents', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->string('kind', 20);
            $t->string('number', 50);
            $t->string('status', 30)->default('draft');
            $t->foreignId('customer_id')->nullable()->constrained('crm_customers')->nullOnDelete();
            $t->foreignId('source_id')->nullable()->constrained('sales_documents')->restrictOnDelete();
            $t->jsonb('customer_snapshot');
            $t->jsonb('seller_snapshot');
            $t->char('currency_code', 3);
            $t->unsignedSmallInteger('currency_precision')->default(2);
            $t->date('issue_date');
            $t->date('due_date')->nullable();
            $t->text('notes')->nullable();
            $t->jsonb('lines');
            $t->decimal('subtotal', 18, 4);
            $t->decimal('discount_total', 18, 4);
            $t->decimal('tax_total', 18, 4);
            $t->decimal('total', 18, 4);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->unique(['tenant_id', 'source_id', 'kind']);
            $t->index(['tenant_id', 'kind', 'status']);
        });
        Schema::create('sales_payments', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->foreignId('document_id')->constrained('sales_documents')->restrictOnDelete();
            $t->decimal('amount', 18, 4);
            $t->date('paid_at');
            $t->string('method', 30);
            $t->string('reference')->nullable();
            $t->uuid('idempotency_key');
            $t->timestamps();
            $t->unique(['tenant_id', 'idempotency_key']);
        });
        Schema::create('sales_document_events', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('document_id')->constrained('sales_documents')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->jsonb('details');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sales_document_events', 'sales_payments', 'sales_documents', 'sales_sequences', 'crm_tickets', 'crm_opportunities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
