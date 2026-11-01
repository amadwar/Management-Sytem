<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['warehouses', 'suppliers', 'item_categories', 'units_of_measure'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->id();
                $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $t->uuid('public_id')->unique();
                $t->string('code', 50);
                $t->string('name');
                $t->string('status', 20)->default('active');
                $t->text('address')->nullable();
                $t->string('email')->nullable();
                $t->string('phone', 80)->nullable();
                $t->timestamps();
                $t->unique(['tenant_id', 'code']);
            });
        }
        Schema::create('inventory_item_profiles', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('catalog_item_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $t->foreignId('unit_id')->constrained('units_of_measure')->restrictOnDelete();
            $t->decimal('minimum_quantity', 18, 4)->default(0);
            $t->timestamps();
        });
        Schema::create('item_identifiers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $t->string('type', 20);
            $t->string('value', 255);
            $t->unique(['tenant_id', 'value']);
            $t->timestamps();
        });
        Schema::create('stock_balances', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 4)->default(0);
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
            $t->unique(['tenant_id', 'warehouse_id', 'catalog_item_id'], 'stock_balance_unique');
        });
        Schema::create('inventory_documents', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->uuid('idempotency_key');
            $t->string('payload_hash', 64);
            $t->string('number', 60);
            $t->string('kind', 30);
            $t->string('status', 30)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('warehouse_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('destination_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('source_id')->nullable()->constrained('inventory_documents')->restrictOnDelete();
            $t->jsonb('supplier_snapshot')->nullable();
            $t->char('currency_code', 3)->nullable();
            $t->decimal('total', 18, 4)->default(0);
            $t->date('document_date');
            $t->text('notes')->nullable();
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->unique(['tenant_id', 'idempotency_key']);
            $t->index(['tenant_id', 'kind', 'status']);
        });
        Schema::create('inventory_lines', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('document_id')->constrained('inventory_documents')->restrictOnDelete();
            $t->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('source_line_id')->nullable()->constrained('inventory_lines')->restrictOnDelete();
            $t->string('name');
            $t->string('unit', 50);
            $t->decimal('quantity', 18, 4);
            $t->decimal('unit_price', 18, 4)->default(0);
            $t->decimal('discount_percent', 7, 4)->default(0);
            $t->decimal('tax_percent', 7, 4)->default(0);
            $t->decimal('total', 18, 4)->default(0);
            $t->decimal('received_quantity', 18, 4)->default(0);
            $t->unsignedInteger('stock_version')->nullable();
            $t->timestamps();
            $t->unique(['document_id', 'catalog_item_id']);
        });
        Schema::create('stock_movements', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('document_id')->constrained('inventory_documents')->restrictOnDelete();
            $t->decimal('quantity_delta', 18, 4);
            $t->decimal('quantity_after', 18, 4);
            $t->string('reason', 30);
            $t->timestamps();
            $t->index(['tenant_id', 'warehouse_id', 'catalog_item_id'], 'stock_movement_lookup');
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'inventory_lines', 'inventory_documents', 'stock_balances', 'item_identifiers', 'inventory_item_profiles', 'units_of_measure', 'item_categories', 'suppliers', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
