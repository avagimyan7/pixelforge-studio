<?php

namespace App\Http\Controllers;

use App\Generations\Credits;
use App\Http\Presenters\GenerationPresenter;
use App\Models\CreditTransaction;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    /** Packs a user can "buy". There are no real payments: buying just adds credits. */
    public const array PACKS = [5, 10, 25];

    public function index(Request $request, Credits $credits): Response
    {
        $user = $request->user();

        return Inertia::render('credits/Index', [
            'balance' => GenerationPresenter::money($credits->balance($user)),
            'available' => GenerationPresenter::money($credits->available($user)),
            'packs' => self::PACKS,
            'transactions' => $user->creditTransactions()->latest('id')->limit(50)->get()
                ->map(fn (CreditTransaction $transaction) => [
                    'id' => $transaction->id,
                    'type' => $transaction->type,
                    'amount' => GenerationPresenter::money($transaction->amount_nano),
                    'generation_id' => $transaction->generation_id,
                    'created_at' => $transaction->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function store(Request $request, Credits $credits): RedirectResponse
    {
        $validated = $request->validate(['amount' => ['required', 'integer', Rule::in(self::PACKS)]]);

        $credits->purchase($request->user(), Money::nanoFromUsd((string) $validated['amount']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added \${$validated['amount']} of credits."]);

        return back();
    }
}
