<?php

use App\Application\Operations\PilotBackup;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Tenant;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function pilotFixture($test): array
{
    $f = financeFixture($test);
    foreach (['organization.update', 'modules.manage', 'sales.payments.void'] as $code) {
        $p = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module_code' => 'core']);
        $f['user']->roles()->first()->permissions()->syncWithoutDetaching([$p->id]);
    }
    app('auth')->forgetGuards();
    $test->seed([ModuleSeeder::class, ReferenceDataSeeder::class]);
    Organization::withoutGlobalScopes()->create(['tenant_id' => $f['tenant']->id, 'public_id' => (string) Str::uuid(), 'legal_name' => 'Pilot company', 'display_name' => 'Furniture test', 'email' => 'pilot@example.test']);

    return $f;
}

it('configures an isolated furniture workspace without changing existing account currencies', function () {
    $f = pilotFixture($this);
    $foreign = Tenant::factory()->create();
    Organization::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'public_id' => (string) Str::uuid(), 'legal_name' => 'Other company', 'display_name' => 'Private', 'email' => 'private@example.test']);
    $profile = ['legal_name' => 'شركة تجربة', 'display_name' => 'معرض تجريبي', 'email' => 'pilot@example.test', 'phone' => '+963000000', 'address' => 'عنوان تجريبي — دمشق', 'tax_number' => '', 'country_id' => Country::query()->where('iso2', 'SY')->value('id'), 'currency_id' => Currency::query()->where('code', 'SYP')->value('id'), 'locale' => 'ar', 'timezone' => 'Asia/Damascus', 'modules' => ['crm', 'sales', 'inventory', 'finance']];
    $this->getJson('/api/v1/onboarding')->assertOk()->assertJsonPath('data.checklist.company', false);
    $this->putJson('/api/v1/onboarding', [...$profile, 'tenant_id' => $foreign->id])->assertOk()->assertJsonPath('data.checklist.company', true)->assertJsonPath('data.profile.locale', 'ar');
    $this->putJson('/api/v1/onboarding', $profile)->assertOk();
    $this->getJson('/api/v1/reference-data')->assertOk()->assertJsonPath('data.defaults.currency_code', 'SYP');
    $this->assertDatabaseCount('finance_accounts', 20);
    $this->assertDatabaseHas('organizations', ['tenant_id' => $foreign->id, 'legal_name' => 'Other company']);
    $this->assertDatabaseHas('tenants', ['id' => $f['tenant']->id, 'timezone' => 'Asia/Damascus']);
    $this->putJson('/api/v1/onboarding', [...$profile, 'modules' => ['hr']])->assertUnprocessable();
    $f['user']->roles()->first()->permissions()->detach(Permission::query()->where('code', 'modules.manage')->value('id'));
    app('auth')->forgetGuards();
    $this->putJson('/api/v1/onboarding', $profile)->assertForbidden();
});

function pilotPaidInvoice($test, array $f): array
{
    $doc = $test->postJson('/api/v1/sales/documents', salesPayload(salesCustomer($f['tenant']), 'invoice'))->assertCreated()->json('data');
    $doc = $test->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'issued', 'version' => $doc['version']])->assertOk()->json('data');
    $key = (string) Str::uuid();
    $payment = ['amount' => '100', 'paid_at' => now()->toDateString(), 'method' => 'cash', 'reference' => 'PILOT', 'idempotency_key' => $key];
    $doc = $test->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertOk()->json('data');

    return [$doc, $payment];
}

it('voids mistaken payments once preserving history and permits a correctly keyed replacement', function () {
    $f = pilotFixture($this);
    [$doc, $payment] = pilotPaidInvoice($this, $f);
    $url = '/api/v1/sales/documents/'.$doc['id'].'/payments/'.$doc['payments'][0]['id'].'/void';
    $data = ['void_date' => now()->toDateString(), 'reason' => 'Recorded against wrong invoice'];
    $this->postJson($url, $data)->assertOk()->assertJsonPath('data.balance', '214.2000')->assertJsonPath('data.status', 'issued')->assertJsonPath('data.payments.0.voided', true);
    $this->postJson($url, $data)->assertOk();
    $this->postJson($url, [...$data, 'reason' => 'Changed'])->assertConflict();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertOk()->assertJsonPath('data.paid_total', '0');
    $payment['idempotency_key'] = (string) Str::uuid();
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', $payment)->assertOk()->assertJsonPath('data.balance', '114.2000')->assertJsonCount(2, 'data.payments');
    $this->assertDatabaseCount('sales_payments', 2);
});

it('atomically reverses a booked collection when voided and prevents booking the voided payment', function () {
    $f = pilotFixture($this);
    [$doc] = pilotPaidInvoice($this, $f);
    $this->postJson('/api/v1/finance/sources/invoice/'.$doc['id'])->assertSuccessful();
    $payment = $doc['payments'][0]['id'];
    $this->postJson('/api/v1/finance/sources/payment/'.$payment, ['cash_account_id' => $f['accounts']['1000']['id']])->assertSuccessful();
    $data = ['void_date' => now()->toDateString(), 'reason' => 'Duplicate receipt'];
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments/'.$payment.'/void', $data)->assertOk();
    $this->getJson('/api/v1/finance/report?currency_code=EUR&from=2000-01-01&to='.now()->toDateString())->assertOk()->assertJsonPath('data.cash_balance', '0.0000');
    $this->postJson('/api/v1/finance/sources/payment/'.$payment, ['cash_account_id' => $f['accounts']['1000']['id']])->assertUnprocessable();
    $this->getJson('/api/v1/finance/sources?currency_code=EUR')->assertOk()->assertJsonPath('data.0.balance', '214.2000')->assertJsonPath('data.0.payments.0.booking_status', 'voided');
    $this->assertDatabaseCount('journal_entries', 3);
});

it('rejects mistaken-payment correction without permission or in a closed period', function () {
    $f = pilotFixture($this);
    [$doc] = pilotPaidInvoice($this, $f);
    $url = '/api/v1/sales/documents/'.$doc['id'].'/payments/'.$doc['payments'][0]['id'].'/void';
    $data = ['void_date' => now()->toDateString(), 'reason' => 'Correction'];
    $this->postJson($url, [...$data, 'void_date' => now()->subDay()->toDateString()])->assertUnprocessable();
    $this->postJson('/api/v1/finance/period/close', ['closed_through' => now()->toDateString()])->assertOk();
    $this->postJson($url, $data)->assertUnprocessable();
    $f['user']->roles()->first()->permissions()->detach(Permission::query()->where('code', 'sales.payments.void')->value('id'));
    app('auth')->forgetGuards();
    $this->postJson($url, $data)->assertForbidden();
    $this->assertDatabaseHas('sales_payments', ['public_id' => $doc['payments'][0]['id'], 'voided_at' => null]);
});

it('encrypts a pilot backup and restores it only into a separate empty migrated database', function () {
    $f = pilotFixture($this);
    $directory = storage_path('framework/testing');
    if (! is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $suffix = bin2hex(random_bytes(5));
    $archive = $directory.'/'.$suffix.'.mdrbackup';
    $target = $directory.'/'.$suffix.'_restore.sqlite';
    touch($target);
    config(['database.connections.pilot_restore' => ['driver' => 'sqlite', 'database' => $target, 'prefix' => '', 'foreign_key_constraints' => true]]);
    try {
        $backup = app(PilotBackup::class);
        $summary = $backup->create($archive);
        expect(file_get_contents($archive))->not->toContain('Furniture test')->not->toContain('pilot@example.test');
        Artisan::call('migrate', ['--database' => 'pilot_restore', '--force' => true]);
        $result = $backup->restore($archive, 'pilot_restore');
        expect($result)->toBe(['tables' => $summary['tables'], 'rows' => $summary['rows']]);
        expect(DB::connection('pilot_restore')->table('organizations')->value('display_name'))->toBe('Furniture test');
        expect(DB::connection('pilot_restore')->table('personal_access_tokens')->count())->toBe(0);
        expect(fn () => $backup->restore($archive, 'pilot_restore'))->toThrow(RuntimeException::class, 'contains business data');
        expect(fn () => $backup->restore($archive, config('database.default')))->toThrow(RuntimeException::class, 'separate connection');
        expect(DB::table('tenants')->where('id', $f['tenant']->id)->exists())->toBeTrue();
    } finally {
        DB::purge('pilot_restore');
        if (file_exists($archive)) {
            unlink($archive);
        }
        if (file_exists($target)) {
            unlink($target);
        }
    }
});
