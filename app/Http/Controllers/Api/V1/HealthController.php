<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class HealthController extends Controller
{
    /**
     * Report whether the API and its MySQL database are reachable.
     *
     * Returns 200 when the database answers a trivial query, 503 otherwise.
     */
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
        } catch (Throwable $e) {
            Log::warning('Health check: database unavailable', ['exception' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'database' => 'unavailable',
            ], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->json([
            'status' => 'ok',
            'database' => 'ok',
        ]);
    }
}
