<?php

namespace App\Services;

use App\Models\PartPriceCache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MarketLookupService
{
    public function getPrices(array $input): array
    {
        $brand = trim($input['brand']);
        $model = trim($input['model']);
        $storage = trim($input['storage'] ?? '');
        $damage = trim($input['damage_description']);

        $damageSignature = Str::lower(Str::limit($damage, 80, ''));
        $cacheKey = hash('sha256', Str::lower("{$brand}|{$model}|{$storage}|{$damageSignature}"));

        $cached = PartPriceCache::where('cache_key', $cacheKey)
            ->where('expires_at', '>', now())
            ->first();

        if ($cached) {
            return [
                'from_cache' => true,
                'estimated_part_cost' => (float) $cached->estimated_part_cost,
                'estimated_labor_risk' => (float) $cached->estimated_labor_risk,
                'estimated_resale_clean' => (float) $cached->estimated_resale_clean,
                'estimated_parts_value' => (float) $cached->estimated_parts_value,
                'salvageable_parts' => $cached->salvageable_parts ?? [],
            ];
        }

        $apiKey = env('GEMINI_API_KEY');
        if (!$apiKey) {
            throw new RuntimeException('Falta GEMINI_API_KEY en el archivo .env');
        }

        $prompt = sprintf(
            "Estima precios realistas actuales en México en pesos mexicanos (MXN) para reacondicionamiento de celulares:\n" .
            "Equipo: %s %s (%s)\n" .
            "Daño reportado: %s\n" .
            "Devuelve ÚNICAMENTE un JSON válido con estas llaves:\n" .
            "- estimated_part_cost: costo estimado en MXN de la refacción necesaria para el daño reportado (0 si no requiere pieza nueva).\n" .
            "- estimated_labor_risk: costo estimado en MXN de mano de obra y riesgo técnico de reparación en México.\n" .
            "- estimated_resale_clean: precio realista en MXN de reventa del equipo funcionando y limpio en México (Marketplace/Mercado Libre).\n" .
            "- estimated_parts_value: valor estimado en MXN al vender piezas sanas por separado (pantalla, batería, cámaras, carcasa, etc.).\n" .
            "- salvageable_parts: lista breve de strings con piezas aprovechables.",
            $brand,
            $model,
            $storage ?: 'capacidad estándar',
            $damage
        );

        $response = Http::timeout(45)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key={$apiKey}", [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $prompt]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'responseMimeType' => 'application/json',
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Error consultando Gemini: ' . $response->body());
        }

        $rawText = $response->json('candidates.0.content.parts.0.text', '{}');
        $clean = preg_replace('/^```json|```$/m', '', trim($rawText));
        $data = json_decode($clean, true);

        if (!is_array($data) || !isset($data['estimated_resale_clean'])) {
            throw new RuntimeException('Respuesta inesperada de Gemini al buscar precios.');
        }

        $record = PartPriceCache::updateOrCreate(
            ['cache_key' => $cacheKey],
            [
                'brand' => $brand,
                'model' => $model,
                'damage_signature' => $damageSignature,
                'estimated_part_cost' => (float) ($data['estimated_part_cost'] ?? 0),
                'estimated_labor_risk' => (float) ($data['estimated_labor_risk'] ?? 300),
                'estimated_resale_clean' => (float) ($data['estimated_resale_clean'] ?? 0),
                'estimated_parts_value' => (float) ($data['estimated_parts_value'] ?? 0),
                'salvageable_parts' => $data['salvageable_parts'] ?? [],
                'expires_at' => now()->addHours(48),
            ]
        );

        return [
            'from_cache' => false,
            'estimated_part_cost' => (float) $record->estimated_part_cost,
            'estimated_labor_risk' => (float) $record->estimated_labor_risk,
            'estimated_resale_clean' => (float) $record->estimated_resale_clean,
            'estimated_parts_value' => (float) $record->estimated_parts_value,
            'salvageable_parts' => $record->salvageable_parts ?? [],
        ];
    }
}
