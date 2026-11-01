<?php

use App\Models\Currency;
use App\Models\FinanceAccount;
use App\Models\Module;
use App\Models\Permission;
use App\Models\SalesDocument;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Str;

function financeFixture($test): array
{
    $tenant = Tenant::factory()->create();
    $user = salesUser($tenant);
    foreach (['finance.view', 'finance.manage', 'finance.post', 'finance.reconcile', 'finance.close'] as $code) {
        $p = Permission::query()->firstOrCreate(['code' => $code], ['name' => $code, 'module_code' => 'finance']);
        $user->roles()->first()->permissions()->syncWithoutDetaching([$p->id]);
    }
    $module = Module::query()->firstOrCreate(['code' => 'finance'], ['name' => 'Finance', 'is_core' => false, 'is_active' => true]);
    TenantModule::withoutGlobalScopes()->create(['tenant_id' => $tenant->id, 'module_id' => $module->id, 'enabled' => true]);
    app('auth')->forgetGuards();
    $test->withToken($user->createToken('finance-test')->plainTextToken);
    $accounts = collect($test->postJson('/api/v1/finance/setup', ['currency_code' => 'EUR'])->assertSuccessful()->json('data'))->keyBy('code');

    return compact('tenant', 'user', 'accounts', 'module');
}

function financePayload(array $f, string $amount = '100.00'): array
{
    return ['idempotency_key' => (string) Str::uuid(), 'kind' => 'expense', 'entry_date' => now()->toDateString(),
        'currency_code' => 'EUR', 'description' => 'Rent / إيجار / Miete', 'reference' => 'INV-1',
        'lines' => [
            ['account_id' => $f['accounts']['5000']['id'], 'debit' => $amount, 'credit' => '0'],
            ['account_id' => $f['accounts']['1010']['id'], 'debit' => '0', 'credit' => $amount],
        ]];
}

function financePosted($test, array $payload): array
{
    $entry = $test->postJson('/api/v1/finance/entries', $payload)->assertSuccessful()->json('data');

    return $test->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertSuccessful()->json('data');
}

it('creates balanced drafts idempotently and posts immutable entries with exact reports', function () {
    $f = financeFixture($this);
    $p = financePayload($f, '0.10');
    $entry = $this->postJson('/api/v1/finance/entries', $p)->assertSuccessful()->assertJsonPath('data.status', 'draft')->json('data');
    $this->postJson('/api/v1/finance/entries', $p)->assertSuccessful()->assertJsonPath('data.id', $entry['id']);
    $this->postJson('/api/v1/finance/entries', [...$p, 'description' => 'Changed'])->assertConflict();
    $url = '/api/v1/finance/report?currency_code=EUR&from=2000-01-01&to='.now()->toDateString();
    $this->getJson($url)->assertSuccessful()->assertJsonPath('data.expenses', '0');
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'cancelled'])->assertUnprocessable();
    $this->putJson('/api/v1/finance/entries/'.$entry['id'], $p)->assertStatus(405);
    $this->deleteJson('/api/v1/finance/entries/'.$entry['id'])->assertStatus(405);
    $this->getJson($url)->assertSuccessful()->assertJsonPath('data.expenses', '0.1000')->assertJsonPath('data.profit', '-0.1000')->assertJsonPath('data.balanced', true);
    $this->assertDatabaseCount('journal_entries', 1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'finance.entry.posted']);
});

it('rejects unbalanced negative dual sided zero oversized and imprecise lines', function () {
    $f = financeFixture($this);
    foreach ([['1', '0', '0', '2'], ['-1', '0', '0', '-1'], ['1', '1', '0', '1'], ['0', '0', '0', '0'], ['0.001', '0', '0', '0.001'], ['10000000000000', '0', '0', '10000000000000']] as [$d1, $c1, $d2, $c2]) {
        $p = financePayload($f);
        $p['lines'][0]['debit'] = $d1;
        $p['lines'][0]['credit'] = $c1;
        $p['lines'][1]['debit'] = $d2;
        $p['lines'][1]['credit'] = $c2;
        $this->postJson('/api/v1/finance/entries', $p)->assertUnprocessable();
    }
    $p = financePayload($f);
    $p['lines'][1]['account_id'] = $p['lines'][0]['account_id'];
    $this->postJson('/api/v1/finance/entries', $p)->assertUnprocessable();
    $this->assertDatabaseCount('journal_entries', 0);
});

it('isolates accounts entries reports sources and cash matching between tenants', function () {
    $f = financeFixture($this);
    $entry = financePosted($this, financePayload($f));
    $foreign = Tenant::factory()->create();
    $foreignAccount = FinanceAccount::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'public_id' => (string) Str::uuid(), 'code' => 'FOREIGN', 'name' => 'Secret', 'type' => 'asset', 'currency_code' => 'EUR', 'currency_precision' => 2, 'is_cash' => true]);
    $p = financePayload($f);
    $p['lines'][1]['account_id'] = $foreignAccount->public_id;
    $this->postJson('/api/v1/finance/entries', $p)->assertNotFound();
    $this->putJson('/api/v1/finance/accounts/'.$foreignAccount->public_id, [...$f['accounts']['1000'], 'code' => 'Changed', 'name' => 'x'])->assertNotFound();
    $this->getJson('/api/v1/finance/accounts/'.$foreignAccount->public_id.'/ledger?from=2000-01-01&to=2099-01-01')->assertNotFound();
    $customer = salesCustomer($foreign);
    $doc = SalesDocument::withoutGlobalScopes()->create(['tenant_id' => $foreign->id, 'public_id' => (string) Str::uuid(), 'number' => 'SECRET', 'kind' => 'invoice', 'status' => 'issued', 'customer_id' => $customer->id, 'customer_snapshot' => [], 'seller_snapshot' => [], 'currency_code' => 'EUR', 'issue_date' => now()->toDateString(), 'lines' => [], 'subtotal' => '1', 'discount_total' => '0', 'tax_total' => '0', 'total' => '1']);
    $this->getJson('/api/v1/finance/sources?currency_code=EUR')->assertSuccessful()->assertJsonCount(0, 'data');
    $this->postJson('/api/v1/finance/sources/invoice/'.$doc->public_id)->assertNotFound();
    $this->getJson('/api/v1/finance/accounts')->assertSuccessful()->assertJsonCount(10, 'data');
    $this->getJson('/api/v1/finance/entries')->assertSuccessful()->assertJsonCount(1, 'data');
});

it('separates currencies and preserves account classifications after use', function () {
    $f = financeFixture($this);
    Currency::query()->create(['code' => 'SYP', 'name' => 'Syrian pound', 'symbol' => '£', 'decimal_places' => 2, 'is_active' => true]);
    $syp = collect($this->postJson('/api/v1/finance/setup', ['currency_code' => 'SYP'])->assertSuccessful()->json('data'))->where('currency_code', 'SYP')->keyBy('code');
    $p = financePayload($f);
    $p['lines'][1]['account_id'] = $syp['1000']['id'];
    $this->postJson('/api/v1/finance/entries', $p)->assertUnprocessable();
    financePosted($this, financePayload($f));
    $a = $f['accounts']['5000'];
    $this->putJson('/api/v1/finance/accounts/'.$a['id'], [...$a, 'type' => 'revenue'])->assertUnprocessable();
    $this->putJson('/api/v1/finance/accounts/'.$a['id'], [...$a, 'name' => 'Office rent', 'is_active' => false])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries', financePayload($f))->assertUnprocessable();
    $this->postJson('/api/v1/finance/setup', ['currency_code' => 'EUR'])->assertSuccessful();
    $this->assertDatabaseCount('finance_accounts', 20);
});

it('reverses through a dated balanced entry once and supports inactive historic accounts', function () {
    $f = financeFixture($this);
    $entry = financePosted($this, financePayload($f));
    $a = $f['accounts']['5000'];
    $this->putJson('/api/v1/finance/accounts/'.$a['id'], [...$a, 'is_active' => false])->assertSuccessful();
    $data = ['entry_date' => now()->toDateString(), 'description' => 'Correct duplicate rent'];
    $reverse = $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', $data)->assertSuccessful()->assertJsonPath('data.status', 'posted')->assertJsonPath('data.is_reversal', true)->json('data');
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', $data)->assertSuccessful()->assertJsonPath('data.id', $reverse['id']);
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', [...$data, 'description' => 'Other'])->assertConflict();
    $this->postJson('/api/v1/finance/entries/'.$reverse['id'].'/reverse', $data)->assertUnprocessable();
    $this->getJson('/api/v1/finance/report?currency_code=EUR&from=2000-01-01&to='.now()->toDateString())->assertSuccessful()->assertJsonPath('data.profit', '0.0000');
    $this->assertDatabaseCount('journal_entries', 2);
});

it('closes periods only after drafts are resolved and disallows backdated writes or reopening', function () {
    $f = financeFixture($this);
    $entry = $this->postJson('/api/v1/finance/entries', financePayload($f))->assertSuccessful()->json('data');
    $this->postJson('/api/v1/finance/period/close', ['closed_through' => now()->toDateString()])->assertUnprocessable();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertSuccessful();
    $this->postJson('/api/v1/finance/period/close', ['closed_through' => now()->toDateString()])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries', financePayload($f))->assertUnprocessable();
    $this->postJson('/api/v1/finance/period/close', ['closed_through' => now()->subDay()->toDateString()])->assertUnprocessable();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', ['entry_date' => now()->toDateString(), 'description' => 'Correction'])->assertUnprocessable();
});

it('matches actual bank lines with dated statement references and audits unmatching', function () {
    $f = financeFixture($this);
    $entry = financePosted($this, financePayload($f));
    $cash = collect($entry['lines'])->firstWhere('is_cash', true);
    $nonCash = collect($entry['lines'])->firstWhere('is_cash', false);
    $data = ['reconciled_at' => now()->toDateString(), 'statement_reference' => 'BANK-2026-01'];
    $this->putJson('/api/v1/finance/lines/'.$nonCash['id'].'/reconciliation', $data)->assertUnprocessable();
    $this->putJson('/api/v1/finance/lines/'.$cash['id'].'/reconciliation', ['reconciled_at' => now()->toDateString()])->assertUnprocessable();
    $this->putJson('/api/v1/finance/lines/'.$cash['id'].'/reconciliation', $data)->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', ['entry_date' => now()->toDateString(), 'description' => 'Correction'])->assertUnprocessable();
    $this->getJson('/api/v1/finance/accounts/'.$f['accounts']['1010']['id'].'/ledger?from=2000-01-01&to=2099-01-01&unmatched=1')->assertSuccessful()->assertJsonCount(0, 'data');
    $this->putJson('/api/v1/finance/lines/'.$cash['id'].'/reconciliation', ['reconciled_at' => null])->assertSuccessful();
    $this->getJson('/api/v1/finance/accounts/'.$f['accounts']['1010']['id'].'/ledger?from=2000-01-01&to=2099-01-01&unmatched=1')->assertSuccessful()->assertJsonCount(1, 'data');
    $this->assertDatabaseHas('journal_lines', ['public_id' => $cash['id'], 'reconciled_at' => null, 'statement_reference' => null]);
});

it('books invoices and existing collections exactly once without duplicating sales payments', function () {
    $f = financeFixture($this);
    $customer = salesCustomer($f['tenant']);
    $doc = $this->postJson('/api/v1/sales/documents', salesPayload($customer, 'invoice'))->assertCreated()->json('data');
    $this->postJson('/api/v1/finance/sources/invoice/'.$doc['id'])->assertUnprocessable();
    $doc = $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'issued', 'version' => $doc['version']])->assertSuccessful()->json('data');
    $book = $this->postJson('/api/v1/finance/sources/invoice/'.$doc['id'])->assertSuccessful()->json('data');
    $this->postJson('/api/v1/finance/sources/invoice/'.$doc['id'])->assertSuccessful()->assertJsonPath('data.id', $book['id']);
    $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/status', ['status' => 'cancelled', 'version' => $doc['version']])->assertUnprocessable();
    $doc = $this->postJson('/api/v1/sales/documents/'.$doc['id'].'/payments', ['amount' => '100', 'paid_at' => now()->toDateString(), 'method' => 'bank_transfer', 'reference' => 'Bank-01', 'idempotency_key' => (string) Str::uuid()])->assertSuccessful()->json('data');
    $payment = $doc['payments'][0];
    $data = ['cash_account_id' => $f['accounts']['1010']['id']];
    $collection = $this->postJson('/api/v1/finance/sources/payment/'.$payment['id'], $data)->assertSuccessful()->json('data');
    $this->postJson('/api/v1/finance/sources/payment/'.$payment['id'], $data)->assertSuccessful()->assertJsonPath('data.id', $collection['id']);
    $this->postJson('/api/v1/finance/sources/payment/'.$payment['id'], ['cash_account_id' => $f['accounts']['1000']['id']])->assertUnprocessable();
    $this->assertDatabaseCount('sales_payments', 1);
    $this->assertDatabaseCount('journal_entries', 2);
    $report = $this->getJson('/api/v1/finance/report?currency_code=EUR&from=2000-01-01&to='.now()->toDateString())->assertSuccessful()->assertJsonPath('data.revenue', '180.0000')->assertJsonPath('data.cash_balance', '100.0000')->json('data');
    expect(collect($report['accounts'])->firstWhere('code', '1100')['closing'])->toBe('114.2000');
    $this->getJson('/api/v1/finance/sources?currency_code=EUR')->assertSuccessful()->assertJsonPath('data.0.booking_status', 'posted')->assertJsonPath('data.0.payments.0.booking_status', 'posted');
    $reverse = ['entry_date' => now()->toDateString(), 'description' => 'Correct ledger'];
    $this->postJson('/api/v1/finance/entries/'.$book['id'].'/reverse', $reverse)->assertUnprocessable();
    $this->postJson('/api/v1/finance/entries/'.$collection['id'].'/reverse', $reverse)->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$book['id'].'/reverse', $reverse)->assertSuccessful();
    $this->postJson('/api/v1/finance/sources/invoice/'.$doc['id'])->assertConflict();
});

it('keeps opening balances separate from period profit and protects CSV cells', function () {
    $f = financeFixture($this);
    $p = financePayload($f, '25');
    $p['entry_date'] = now()->subDay()->toDateString();
    financePosted($this, $p);
    $a = $f['accounts']['5000'];
    $this->putJson('/api/v1/finance/accounts/'.$a['id'], [...$a, 'name' => '=DANGEROUS()'])->assertSuccessful();
    $url = '/api/v1/finance/report?currency_code=EUR&from='.now()->toDateString().'&to='.now()->toDateString();
    $report = $this->getJson($url)->assertSuccessful()->assertJsonPath('data.profit', '0')->json('data');
    expect(collect($report['accounts'])->firstWhere('code', '5000')['opening'])->toBe('25.0000');
    $csv = $this->get($url.'&format=csv')->assertSuccessful()->assertDownload('finance-trial-balance.csv');
    expect($csv->streamedContent())->toContain("'=DANGEROUS()");
    $this->getJson('/api/v1/finance/accounts/'.$a['id'].'/ledger?from='.now()->toDateString().'&to='.now()->toDateString())->assertSuccessful()->assertJsonPath('opening', '25.0000')->assertJsonCount(0, 'data');
});

it('enforces finance module and distinct posting reconciliation and closing permissions', function () {
    $f = financeFixture($this);
    $entry = $this->postJson('/api/v1/finance/entries', financePayload($f))->assertSuccessful()->json('data');
    $f['user']->roles()->first()->permissions()->detach(Permission::query()->whereIn('code', ['finance.post', 'finance.reconcile', 'finance.close'])->pluck('id'));
    app('auth')->forgetGuards();
    $this->getJson('/api/v1/finance/accounts')->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertForbidden();
    $this->postJson('/api/v1/finance/period/close', ['closed_through' => now()->toDateString()])->assertForbidden();
    $this->putJson('/api/v1/finance/lines/'.(string) Str::uuid().'/reconciliation', ['reconciled_at' => null])->assertForbidden();
    TenantModule::withoutGlobalScopes()->where('tenant_id', $f['tenant']->id)->where('module_id', $f['module']->id)->update(['enabled' => false]);
    $this->getJson('/api/v1/finance/accounts')->assertForbidden();
});

it('revalidates deactivated draft accounts on posting and permits draft cancellation', function () {
    $f = financeFixture($this);
    $entry = $this->postJson('/api/v1/finance/entries', financePayload($f))->assertSuccessful()->json('data');
    $a = $f['accounts']['5000'];
    $this->putJson('/api/v1/finance/accounts/'.$a['id'], [...$a, 'is_active' => false])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertUnprocessable();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'cancelled'])->assertSuccessful();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/status', ['status' => 'posted'])->assertUnprocessable();
    $this->assertDatabaseHas('journal_entries', ['public_id' => $entry['id'], 'status' => 'cancelled', 'posted_at' => null]);
});

it('rejects future and predating reversal dates and retains historical report results', function () {
    $f = financeFixture($this);
    $p = financePayload($f);
    $this->postJson('/api/v1/finance/entries', [...$p, 'entry_date' => now()->addDay()->toDateString()])->assertUnprocessable();
    $p['entry_date'] = now()->subDay()->toDateString();
    $entry = financePosted($this, $p);
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', ['entry_date' => now()->subDays(2)->toDateString(), 'description' => 'Correction'])->assertUnprocessable();
    $this->postJson('/api/v1/finance/entries/'.$entry['id'].'/reverse', ['entry_date' => now()->toDateString(), 'description' => 'Correction'])->assertSuccessful();
    $this->getJson('/api/v1/finance/report?currency_code=EUR&from=2000-01-01&to='.now()->subDay()->toDateString())->assertSuccessful()->assertJsonPath('data.expenses', '100.0000');
    $this->getJson('/api/v1/finance/report?currency_code=EUR&from='.now()->toDateString().'&to='.now()->subDay()->toDateString())->assertUnprocessable();
});

it('serves German invoice PDFs with translated headings and decimal separators', function () {
    $f = financeFixture($this);
    $doc = $this->postJson('/api/v1/sales/documents', salesPayload(salesCustomer($f['tenant']), 'invoice'))->assertCreated()->json('data');
    $html = view('sales.document', ['data' => $doc, 'locale' => 'de'])->render();
    expect($html)->toContain('lang="de"')->toContain('Rechnung')->toContain('214,20')->toContain('ENTWURF')->not->toContain('Balance due');
    $pdf = $this->get('/api/v1/sales/documents/'.$doc['id'].'/pdf?locale=de')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF-');
    $this->getJson('/api/v1/sales/documents/'.$doc['id'].'/pdf?locale=invalid')->assertUnprocessable();
});
