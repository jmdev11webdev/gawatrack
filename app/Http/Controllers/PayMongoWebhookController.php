<?php

namespace App\Http\Controllers;

use App\Actions\ProcessPayMongoWebhookAction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayMongoWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessPayMongoWebhookAction $action): JsonResponse
    {
        $result = $action->handle($request->json()->all());

        if (! $result['accepted']) {
            return response()->json([
                'received' => true,
                'accepted' => false,
                'message' => $result['reason'],
            ], 422);
        }

        return response()->json([
            'received' => true,
            'duplicate' => $result['duplicate'],
        ], 200);
    }
}
