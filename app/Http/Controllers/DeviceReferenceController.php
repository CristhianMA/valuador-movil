<?php

namespace App\Http\Controllers;

use App\Models\DeviceReference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceReferenceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'references' => DeviceReference::orderBy('brand')
                ->orderBy('model')
                ->orderBy('storage')
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'brand' => 'required|string|max:60',
            'model' => 'required|string|max:100',
            'storage' => 'nullable|string|max:30',
            'display_cost' => 'nullable|numeric|min:0',
            'battery_cost' => 'nullable|numeric|min:0',
            'back_cover_cost' => 'nullable|numeric|min:0',
            'resale_price' => 'required|numeric|min:0',
            'parts_value' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $brand = trim($validated['brand']);
        $model = trim($validated['model']);
        $storage = isset($validated['storage']) && trim($validated['storage']) !== ''
            ? trim($validated['storage'])
            : null;

        $reference = DeviceReference::updateOrCreate(
            [
                'brand' => $brand,
                'model' => $model,
                'storage' => $storage,
            ],
            [
                'display_cost' => round((float) ($validated['display_cost'] ?? 0), 2),
                'battery_cost' => round((float) ($validated['battery_cost'] ?? 0), 2),
                'back_cover_cost' => round((float) ($validated['back_cover_cost'] ?? 0), 2),
                'resale_price' => round((float) $validated['resale_price'], 2),
                'parts_value' => round((float) ($validated['parts_value'] ?? 0), 2),
                'notes' => isset($validated['notes']) && trim($validated['notes']) !== ''
                    ? trim($validated['notes'])
                    : null,
            ]
        );

        return response()->json([
            'reference' => $reference,
        ], 201);
    }

    public function destroy(DeviceReference $deviceReference): JsonResponse
    {
        $deviceReference->delete();

        return response()->json([
            'deleted' => true,
        ]);
    }
}
