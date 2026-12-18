<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loyalty\SendMessageRequest;
use App\Models\LoyaltyMessage;
use App\Models\LoyaltyProgram;
use App\Services\Loyalty\LoyaltyMessageService;
use App\Services\Loyalty\MapsLinkResolver;
use App\Support\Actor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Messages from the restaurant to the members of a loyalty program, shown on their Wallet passes (Faza 3). */
final class LoyaltyMessageController extends Controller
{
    public function __construct(private readonly LoyaltyMessageService $messages) {}

    /** The program's sent messages (newest first) and how many members each audience reaches right now. */
    public function index(LoyaltyProgram $program): JsonResponse
    {
        $sent = LoyaltyMessage::query()
            ->where('program_id', $program->getKey())
            ->latest('created_at')
            ->limit(50)
            ->get();

        $reach = [];
        foreach (LoyaltyMessage::AUDIENCES as $audience) {
            $reach[$audience] = $this->messages->reach($program, $audience);
        }

        return response()->json([
            'data' => $sent->map(static fn (LoyaltyMessage $m): array => self::view($m))->values()->all(),
            'reach' => $reach,
            'daily_limit' => LoyaltyMessageService::DAILY_LIMIT,
        ]);
    }

    public function store(SendMessageRequest $request, LoyaltyProgram $program): JsonResponse
    {
        $message = $this->messages->send(
            Actor::fromRequest($request),
            $program,
            $request->string('body')->toString(),
            $request->string('audience')->toString(),
        );

        return response()->json(['data' => self::view($message)], 201);
    }

    /** Coordinates of a Google Maps link (also the short share links), for the restaurant's place on the pass. */
    public function resolveLocation(Request $request, MapsLinkResolver $resolver): JsonResponse
    {
        $request->validate(['url' => ['required', 'string', 'max:2000']]);
        $found = $resolver->resolve($request->string('url')->toString());
        if ($found === null) {
            return response()->json(['message' => 'No coordinates found in this link.', 'code' => 'LOCATION_NOT_FOUND'], 422);
        }

        return response()->json(['data' => $found]);
    }

    /** @return array<string, mixed> */
    private static function view(LoyaltyMessage $m): array
    {
        return [
            'id' => $m->id,
            'kind' => $m->kind,
            'audience' => $m->audience,
            'body' => $m->body,
            'recipients' => $m->recipients,
            'wallet_devices' => $m->wallet_devices,
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }
}
