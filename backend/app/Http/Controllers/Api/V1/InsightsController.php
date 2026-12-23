<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\InsightsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Figures for the charts at the top of the dashboard's pages; each has the permission of its page. */
final class InsightsController extends Controller
{
    public function __construct(private readonly InsightsService $insights) {}

    public function overview(Request $request): JsonResponse
    {
        $days = in_array($request->integer('days', 30), [7, 30, 90], true) ? $request->integer('days', 30) : 30;

        return response()->json(['data' => $this->insights->overview(
            $this->tenant()->require(),
            $days,
            $this->user($request)->hasPermission(Permission::CustomersView),
        )]);
    }

    public function vouchers(): JsonResponse
    {
        return response()->json(['data' => $this->insights->vouchers($this->tenant()->require())]);
    }

    public function customers(): JsonResponse
    {
        return response()->json(['data' => $this->insights->customers($this->tenant()->require())]);
    }

    public function loyalty(Request $request): JsonResponse
    {
        $request->validate(['program_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->insights->loyalty(
            $this->tenant()->require(),
            $request->filled('program_id') ? $request->string('program_id')->toString() : null,
        )]);
    }

    public function team(): JsonResponse
    {
        return response()->json(['data' => $this->insights->team($this->tenant()->require())]);
    }

    public function devices(): JsonResponse
    {
        return response()->json(['data' => $this->insights->devices($this->tenant()->require())]);
    }

    public function audit(): JsonResponse
    {
        return response()->json(['data' => $this->insights->audit($this->tenant()->require())]);
    }
}
