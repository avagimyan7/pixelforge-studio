<?php

namespace App\Http\Controllers;

use App\Generations\CreateGeneration;
use App\Generations\Credits;
use App\Http\Presenters\GenerationPresenter;
use App\Http\Requests\EstimateRequest;
use App\Http\Requests\GenerationRequest;
use App\Models\Generation;
use App\Pixelforge\PixelforgeException;
use App\Pixelforge\PricingRepository;
use App\Pricing\CostCalculator;
use App\Pricing\PriceList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function create(Request $request, Credits $credits): Response
    {
        return Inertia::render('generations/Create', [
            'sizes' => PriceList::SIZES,
            'qualities' => PriceList::QUALITIES,
            'available' => GenerationPresenter::money($credits->available($request->user())),
            'retry' => $this->prefill($request),
        ]);
    }

    public function estimate(EstimateRequest $request, PricingRepository $pricing, CostCalculator $calculator): JsonResponse
    {
        try {
            $prices = $pricing->current();
        } catch (PixelforgeException) {
            return response()->json(['message' => 'Pixelforge pricing is unavailable right now.'], 503);
        }

        $input = $request->generation();
        $prompt = $input['prompt'];
        $estimate = $calculator->estimate($prices, $prompt, $input['size'], $input['quality'], $input['reference_images']);
        $textTokens = (int) ceil(mb_strlen($prompt) / $prices->charactersPerTextToken());

        return response()->json([
            'typical' => GenerationPresenter::money($estimate->userTypicalNano),
            'max' => GenerationPresenter::money($estimate->userMaxNano),
            'tokens' => [
                'input_text' => ['typical' => $textTokens, 'max' => (int) ceil($textTokens * (1 + $prices->textTokenVariance()))],
                'input_image' => count($input['reference_images']) * $prices->tokensPerReferenceImage(),
                'output' => $prices->outputTokens($input['quality'], $input['size']),
                'reasoning' => $prices->reasoningTokens($input['quality']),
            ],
            'rates' => $prices->rates,
            'markup_percent' => CostCalculator::MARKUP_PERCENT,
        ]);
    }

    public function store(GenerationRequest $request, CreateGeneration $createGeneration): RedirectResponse
    {
        try {
            $createGeneration->handle($request->user(), $request->generation());
        } catch (PixelforgeException) {
            throw ValidationException::withMessages([
                'prompt' => 'Pixelforge pricing is unavailable right now, so we can\'t price this generation. Please try again in a moment.',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Generation queued. It usually takes 10 to 40 seconds.']);

        return to_route('generations.index');
    }

    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest()->paginate(24);

        return Inertia::render('generations/Index', [
            'generations' => $generations->through(fn (Generation $generation) => GenerationPresenter::present($generation)),
        ]);
    }

    /** @return array<string, mixed>|null the parameters of a generation the user wants to run again */
    private function prefill(Request $request): ?array
    {
        $generation = $request->user()->generations()->whereKey($request->string('retry')->toString())->first();

        return $generation?->only(['prompt', 'size', 'quality', 'reference_images']);
    }
}
