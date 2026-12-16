<?php

namespace App\Http\Controllers;

use App\Acars\Exception\AcarsRequestException;
use App\Exceptions\Acars\PdcActionNotAllowedException;
use App\Exceptions\Acars\PdcInvalidStatusException;
use App\Http\Requests\Acars\SendPdcClearance;
use App\Models\Acars\PdcRequest;
use App\Services\Acars\PdcService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class PdcController
{
    public function __construct(private readonly PdcService $service) {}

    public function index(): JsonResponse
    {
        return response()->json(
            $this->service->openRequests()->map(fn (PdcRequest $request) => $request->toPluginArray())
        );
    }

    public function clearance(SendPdcClearance $httpRequest, PdcRequest $pdcRequest): JsonResponse
    {
        return $this->perform(
            fn () => $this->service->sendClearance($pdcRequest, Auth::id(), $httpRequest->validated())
        );
    }

    public function standby(PdcRequest $pdcRequest): JsonResponse
    {
        return $this->perform(fn () => $this->service->standby($pdcRequest, Auth::id()));
    }

    public function voice(PdcRequest $pdcRequest): JsonResponse
    {
        return $this->perform(fn () => $this->service->revertToVoice($pdcRequest, Auth::id()));
    }

    private function perform(Closure $action): JsonResponse
    {
        try {
            $action();
        } catch (PdcActionNotAllowedException|PdcInvalidStatusException|AcarsRequestException $exception) {
            return match (true) {
                $exception instanceof PdcActionNotAllowedException => response()->json(['message' => $exception->getMessage()], 403),
                $exception instanceof PdcInvalidStatusException => response()->json(['message' => $exception->getMessage()], 409),
                default => response()->json(['message' => 'Failed to send message via Hoppie'], 502),
            };
        }

        return response()->json();
    }
}
