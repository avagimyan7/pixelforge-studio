<?php

namespace App\Generations;

use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;

/**
 * The credit ledger. A balance is the sum of a user's transactions, so it can
 * never drift from the history that explains it.
 */
class Credits
{
    public function balance(User $user): int
    {
        return (int) $user->creditTransactions()->sum('amount_nano');
    }

    /**
     * What the user can still spend: the balance minus the most that each
     * unfinished generation can cost. The real cost never exceeds that maximum,
     * so a balance never goes below zero.
     */
    public function available(User $user): int
    {
        return $this->balance($user) - (int) $user->generations()->inFlight()->sum('estimate_max_nano');
    }

    public function purchase(User $user, int $amountNano): CreditTransaction
    {
        return $user->creditTransactions()->create([
            'type' => CreditTransaction::PURCHASE,
            'amount_nano' => $amountNano,
        ]);
    }

    /**
     * Charge a succeeded generation. Called once, when the generation first
     * becomes succeeded; the unique index on generation_id backs that up.
     */
    public function charge(Generation $generation): void
    {
        CreditTransaction::query()->create([
            'user_id' => $generation->user_id,
            'type' => CreditTransaction::CHARGE,
            'amount_nano' => -$generation->user_cost_nano,
            'generation_id' => $generation->id,
        ]);
    }
}
