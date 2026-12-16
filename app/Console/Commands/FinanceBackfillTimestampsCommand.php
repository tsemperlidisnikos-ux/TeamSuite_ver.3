<?php

namespace App\Console\Commands;

use App\Models\Expense;
use App\Models\Revenue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FinanceBackfillTimestampsCommand extends Command
{
    protected $signature = 'finance:backfill-timestamps
                            {--club= : Optional club id}
                            {--dry-run : Report counts without writing}';

    protected $description = 'Set created_at from occurred_on where finance rows have null created_at (import hygiene).';

    public function handle(): int
    {
        $clubId = $this->option('club');
        $dryRun = (bool) $this->option('dry-run');

        $revenueQuery = Revenue::query()->withoutGlobalScopes()->whereNull('created_at');
        $expenseQuery = Expense::query()->withoutGlobalScopes()->whereNull('created_at');

        if (is_string($clubId) && $clubId !== '') {
            $revenueQuery->where('club_id', $clubId);
            $expenseQuery->where('club_id', $clubId);
        }

        $revenueCount = (clone $revenueQuery)->count();
        $expenseCount = (clone $expenseQuery)->count();

        $this->info("Revenues with null created_at: {$revenueCount}");
        $this->info("Expenses with null created_at: {$expenseCount}");

        if ($dryRun || ($revenueCount === 0 && $expenseCount === 0)) {
            return self::SUCCESS;
        }

        // Some imports stored year 0026 instead of 2026; skip invalid dates.
        $createdExpr = 'CASE
            WHEN occurred_on IS NOT NULL
                AND YEAR(occurred_on) BETWEEN 2000 AND 2100
            THEN TIMESTAMP(occurred_on)
            ELSE CURRENT_TIMESTAMP
        END';

        $updatedRevenues = $revenueQuery->update([
            'created_at' => DB::raw($createdExpr),
            'updated_at' => DB::raw('COALESCE(updated_at, '.$createdExpr.')'),
        ]);

        $updatedExpenses = $expenseQuery->update([
            'created_at' => DB::raw($createdExpr),
            'updated_at' => DB::raw('COALESCE(updated_at, '.$createdExpr.')'),
        ]);

        $this->info("Updated revenues: {$updatedRevenues}");
        $this->info("Updated expenses: {$updatedExpenses}");

        return self::SUCCESS;
    }
}
