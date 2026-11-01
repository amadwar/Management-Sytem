<?php

namespace App\Application\Finance;

use App\Domain\Tenancy\TenantContext;
use App\Models\FinanceAccount;
use App\Models\JournalLine;
use App\Models\Tenant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

final class FinancialReports
{
    public function snapshot(callable $read): mixed
    {
        return DB::transaction(function () use ($read) {
            // Finance writes take an exclusive lock on this same row.
            Tenant::query()->whereKey(app(TenantContext::class)->id())->sharedLock()->firstOrFail();

            return $read();
        });
    }

    public function trialBalance(string $currency, string $from, string $to): array
    {
        return $this->snapshot(fn () => $this->calculate($currency, $from, $to));
    }

    private function calculate(string $currency, string $from, string $to): array
    {
        $accounts = FinanceAccount::query()->where('currency_code', $currency)->orderBy('code')->get();
        $totals = [];
        foreach ($accounts as $account) {
            $totals[$account->id] = ['opening' => BigDecimal::zero(), 'debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero()];
        }
        JournalLine::query()->whereIn('account_id', $accounts->pluck('id'))
            ->whereHas('entry', fn ($q) => $q->where('status', 'posted')->where('entry_date', '<=', $to))
            ->with('entry')->chunkById(500, function ($lines) use (&$totals, $from): void {
                foreach ($lines as $line) {
                    $row = &$totals[$line->account_id];
                    if ($line->entry->entry_date < $from) {
                        $row['opening'] = $row['opening']->plus($line->debit)->minus($line->credit);
                    } else {
                        $row['debit'] = $row['debit']->plus($line->debit);
                        $row['credit'] = $row['credit']->plus($line->credit);
                    }
                    unset($row);
                }
            });
        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();
        $revenue = BigDecimal::zero();
        $expense = BigDecimal::zero();
        $cash = BigDecimal::zero();
        $rows = [];
        foreach ($accounts as $account) {
            $t = $totals[$account->id];
            $movement = $t['debit']->minus($t['credit']);
            $closing = $t['opening']->plus($movement);
            $debit = $debit->plus($t['debit']);
            $credit = $credit->plus($t['credit']);
            if ($account->type === 'revenue') {
                $revenue = $revenue->minus($movement);
            }
            if ($account->type === 'expense') {
                $expense = $expense->plus($movement);
            }
            if ($account->is_cash) {
                $cash = $cash->plus($closing);
            }
            $rows[] = [
                'id' => $account->public_id, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type,
                'is_cash' => $account->is_cash, 'opening' => (string) $t['opening'], 'debit' => (string) $t['debit'],
                'credit' => (string) $t['credit'], 'closing' => (string) $closing,
            ];
        }

        return ['currency_code' => $currency, 'from' => $from, 'to' => $to, 'accounts' => $rows,
            'debit' => (string) $debit, 'credit' => (string) $credit, 'balanced' => $debit->isEqualTo($credit),
            'revenue' => (string) $revenue, 'expenses' => (string) $expense, 'profit' => (string) $revenue->minus($expense),
            'cash_balance' => (string) $cash];
    }

    public function opening(FinanceAccount $account, string $from): string
    {
        $amount = BigDecimal::zero();
        JournalLine::query()->where('account_id', $account->id)->whereHas('entry', fn ($q) => $q->where('status', 'posted')->where('entry_date', '<', $from))
            ->chunkById(500, function ($lines) use (&$amount): void {
                foreach ($lines as $line) {
                    $amount = $amount->plus($line->debit)->minus($line->credit);
                }
            });

        return (string) $amount;
    }
}
