<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loyalty\SaveProgramRequest;
use App\Http\Requests\Loyalty\SaveRewardRequest;
use App\Http\Resources\LoyaltyProgramResource;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** The restaurant's loyalty programs and rewards (decision 2026-12-16). */
final class LoyaltyProgramController extends Controller
{
    public function __construct(private readonly LoyaltyProgramService $programs) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:active,archived']]);

        $programs = LoyaltyProgram::query()
            ->with('rewards')
            ->withCount('cards')
            ->when($request->string('status')->toString() !== '', static fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('created_at')
            ->get();

        return LoyaltyProgramResource::collection($programs);
    }

    public function store(SaveProgramRequest $request): JsonResponse
    {
        $program = $this->programs->create(Actor::fromRequest($request), $request->validated());

        return LoyaltyProgramResource::make($program->loadCount('cards'))->response()->setStatusCode(201);
    }

    public function show(LoyaltyProgram $program): LoyaltyProgramResource
    {
        return LoyaltyProgramResource::make($program->load('rewards')->loadCount('cards'));
    }

    public function update(SaveProgramRequest $request, LoyaltyProgram $program): LoyaltyProgramResource
    {
        return LoyaltyProgramResource::make($this->programs->update(Actor::fromRequest($request), $program, $request->validated())->loadCount('cards'));
    }

    public function archive(Request $request, LoyaltyProgram $program): LoyaltyProgramResource
    {
        return LoyaltyProgramResource::make($this->programs->archive(Actor::fromRequest($request), $program)->loadCount('cards'));
    }

    public function storeReward(SaveRewardRequest $request, LoyaltyProgram $program): JsonResponse
    {
        /** @var array{name: string, description?: string|null, cost: int} $data */
        $data = $request->validated();
        $reward = $this->programs->addReward(Actor::fromRequest($request), $program, $data);

        return response()->json(['data' => LoyaltyProgramResource::reward($reward)], 201);
    }

    public function updateReward(SaveRewardRequest $request, LoyaltyReward $reward): JsonResponse
    {
        $reward = $this->programs->updateReward(Actor::fromRequest($request), $reward, $request->validated());

        return response()->json(['data' => LoyaltyProgramResource::reward($reward)]);
    }

    public function destroyReward(Request $request, LoyaltyReward $reward): Response
    {
        $this->programs->deleteReward(Actor::fromRequest($request), $reward);

        return response()->noContent();
    }
}
