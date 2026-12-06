<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line in a user's credit ledger, in signed nanodollars. Credits are US dollars.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property int $amount_nano
 * @property string|null $generation_id
 */
class CreditTransaction extends Model
{
    public const string PURCHASE = 'purchase';

    public const string CHARGE = 'charge';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_nano' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
