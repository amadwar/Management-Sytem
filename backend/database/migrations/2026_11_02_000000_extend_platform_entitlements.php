<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t): void {
            $t->boolean('billing_enforced')->default(false);
            $t->unsignedInteger('platform_version')->default(1);
        });
        Schema::table('plans', function (Blueprint $t): void {
            $t->text('description')->nullable();
            $t->json('modules')->nullable();
            $t->unsignedSmallInteger('trial_days')->default(14);
            $t->unsignedInteger('users_limit')->nullable();
            $t->unsignedInteger('branches_limit')->nullable();
            $t->unsignedInteger('version')->default(1);
        });
        DB::table('plans')->update(['modules' => json_encode(['crm', 'sales', 'inventory', 'finance'])]);
        Schema::table('subscriptions', function (Blueprint $t): void {
            $t->uuid('public_id')->nullable()->unique();
            $t->string('kind', 20)->default('paid');
            $t->json('plan_snapshot')->nullable();
            $t->uuid('request_key')->nullable();
            $t->char('request_hash', 64)->nullable();
            $t->text('reason')->nullable();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->unique(['tenant_id', 'request_key']);
        });
        DB::table('subscriptions')->orderBy('id')->each(function ($row): void {
            DB::table('subscriptions')->where('id', $row->id)->update(['public_id' => (string) Str::uuid()]);
        });
        Schema::create('tenant_module_overrides', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('module_id')->constrained()->cascadeOnDelete();
            $t->boolean('enabled');
            $t->timestamps();
            $t->unique(['tenant_id', 'module_id']);
        });
        Schema::create('tenant_permission_blocks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['tenant_id', 'permission_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_permission_blocks');
        Schema::dropIfExists('tenant_module_overrides');
        Schema::table('subscriptions', function (Blueprint $t): void {
            $t->dropForeign(['assigned_by']);
            $t->dropUnique(['tenant_id', 'request_key']);
            $t->dropUnique(['public_id']);
            $t->dropColumn(['public_id', 'kind', 'plan_snapshot', 'request_key', 'request_hash', 'reason', 'assigned_by', 'cancelled_at', 'version']);
        });
        Schema::table('plans', fn (Blueprint $t) => $t->dropColumn(['description', 'modules', 'trial_days', 'users_limit', 'branches_limit', 'version']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['billing_enforced', 'platform_version']));
    }
};
