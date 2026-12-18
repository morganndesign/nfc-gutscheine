<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Loyalty;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoyaltyProgramResource;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramImage;
use App\Services\Loyalty\LoyaltyProgramImageService;
use App\Support\Actor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/** The pictures of a program's Wallet pass (logo, strip, stamp): the dashboard shows, uploads and removes them. */
final class LoyaltyProgramImageController extends Controller
{
    public function __construct(private readonly LoyaltyProgramImageService $images) {}

    public function show(LoyaltyProgram $program, string $kind): Response
    {
        $image = LoyaltyProgramImage::query()->where('program_id', $program->getKey())->where('kind', $kind)->first();
        $png = $image?->png();
        abort_if($png === null, 404);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            // The URL carries the version: private caches may keep it.
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function store(Request $request, LoyaltyProgram $program, string $kind): LoyaltyProgramResource
    {
        $request->validate(['image' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:4096']]);
        /** @var UploadedFile $file */
        $file = $request->file('image');
        $program = $this->images->store(Actor::fromRequest($request), $program, $kind, $file);

        return LoyaltyProgramResource::make($program->load('rewards')->loadCount('cards'));
    }

    public function destroy(Request $request, LoyaltyProgram $program, string $kind): LoyaltyProgramResource
    {
        $program = $this->images->remove(Actor::fromRequest($request), $program, $kind);

        return LoyaltyProgramResource::make($program->load('rewards')->loadCount('cards'));
    }
}
