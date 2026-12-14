<?php

namespace App\Services;

use App\Models\DeviceReference;
use App\Models\PartPriceCache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MarketLookupService
{
    public function getPrices(array $input): array
    {
        $brand = $this->normalizeBrand((string) $input['brand']);
        $model = $this->normalizeModel((string) $input['model']);
        $storage = $this->normalizeStorage((string) ($input['storage'] ?? ''));
        $damage = $this->cleanSpaces((string) $input['damage_description']);

        $this->assertBrandModelMatch($brand, $model);

        $reference = $this->findDeviceReference($brand, $model, $storage);
        if ($reference) {
            return $this->formatReferenceRecord($reference, $brand, $model, $storage, $damage);
        }

        $damageSignature = Str::lower(Str::limit($damage, 80, ''));
        $cacheKey = hash('sha256', Str::lower("{$brand}|{$model}|{$storage}|{$damageSignature}"));

        $cached = PartPriceCache::where('cache_key', $cacheKey)
            ->where('expires_at', '>', now())
            ->first();

        if ($cached) {
            return $this->formatCacheRecord($cached, true, $brand, $model, $storage);
        }

        $apiKey = config('services.gemini.key') ?: env('GEMINI_API_KEY');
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

        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key={$apiKey}";
        $payload = [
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
        ];

        $response = null;
        $maxAttempts = 3;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $response = Http::timeout(45)->post($url, $payload);

            if ($response->successful()) {
                break;
            }

            if (in_array($response->status(), [429, 503], true) && $attempt < $maxAttempts) {
                usleep($attempt * 600000);
                continue;
            }

            break;
        }

        if (!$response || $response->failed()) {
            $fallback = PartPriceCache::whereRaw('LOWER(brand) = ?', [Str::lower($brand)])
                ->whereRaw('LOWER(model) = ?', [Str::lower($model)])
                ->latest('updated_at')
                ->first();

            if ($fallback) {
                return $this->formatCacheRecord($fallback, true, $brand, $model, $storage);
            }

            if ($response && in_array($response->status(), [429, 503], true)) {
                return [
                    'from_cache' => true,
                    'source' => 'fallback',
                    'normalized_brand' => $brand,
                    'normalized_model' => $model,
                    'normalized_storage' => $storage,
                    'estimated_part_cost' => 650.0,
                    'estimated_labor_risk' => 350.0,
                    'estimated_resale_clean' => 1800.0,
                    'estimated_parts_value' => 700.0,
                    'salvageable_parts' => ['Batería', 'Cámaras', 'Placa / Flexores'],
                ];
            }

            throw new RuntimeException('Error consultando Gemini: ' . ($response ? $response->body() : 'Sin respuesta'));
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

        return $this->formatCacheRecord($record, false, $brand, $model, $storage);
    }

    private function findDeviceReference(string $brand, string $model, string $storage): ?DeviceReference
    {
        $brandLower = Str::lower($brand);
        $modelLower = Str::lower($model);
        $storageLower = Str::lower($storage);

        $baseQuery = DeviceReference::whereRaw('LOWER(brand) = ?', [$brandLower])
            ->whereRaw('LOWER(model) = ?', [$modelLower]);

        if ($storageLower !== '') {
            $exactStorage = (clone $baseQuery)
                ->whereRaw('LOWER(COALESCE(storage, "")) = ?', [$storageLower])
                ->first();

            if ($exactStorage) {
                return $exactStorage;
            }
        }

        return (clone $baseQuery)
            ->orderByRaw('CASE WHEN storage IS NULL OR storage = "" THEN 0 ELSE 1 END')
            ->first();
    }

    private function formatReferenceRecord(
        DeviceReference $ref,
        string $brand,
        string $model,
        string $storage,
        string $damage
    ): array {
        $dmg = Str::lower($damage);

        $needsDisplay = preg_match('/\b(display|pantalla|tactil|táctil|touch|mancha|linea|línea|verde|negra|sin imagen|rota|estrellada)\b/u', $dmg) === 1;
        $needsBattery = preg_match('/\b(bateria|batería|pila|inflada|se apaga|carga rapido|carga rápido|duracion|duración)\b/u', $dmg) === 1;
        $needsBackCover = preg_match('/\b(tapa|carcasa|trasera|golpeada|quebrada|marco)\b/u', $dmg) === 1;

        $displayCost = (float) $ref->display_cost;
        $batteryCost = (float) $ref->battery_cost;
        $backCoverCost = (float) $ref->back_cover_cost;

        $partCost = 0.0;
        if ($needsDisplay) {
            $partCost += $displayCost;
        }
        if ($needsBattery) {
            $partCost += $batteryCost;
        }
        if ($needsBackCover) {
            $partCost += $backCoverCost;
        }

        if (!$needsDisplay && !$needsBattery && !$needsBackCover) {
            $partCost = max($displayCost, $batteryCost, $backCoverCost);
        }

        $resalePrice = (float) $ref->resale_price;
        $laborRisk = $partCost > 0
            ? round(min(1200.0, max(250.0, $partCost * 0.25)), 2)
            : 250.0;

        $partsValue = (float) $ref->parts_value > 0
            ? (float) $ref->parts_value
            : round(max(0.0, $resalePrice * 0.45), 2);

        $cachedParts = PartPriceCache::whereRaw('LOWER(brand) = ?', [Str::lower($brand)])
            ->whereRaw('LOWER(model) = ?', [Str::lower($model)])
            ->whereNotNull('salvageable_parts')
            ->latest('updated_at')
            ->value('salvageable_parts');

        $salvageableParts = is_array($cachedParts) && count($cachedParts) > 0
            ? $cachedParts
            : ['Pantalla / Módulo', 'Batería', 'Cámaras', 'Placa lógica y flexores'];

        return [
            'from_cache' => true,
            'source' => 'catalog',
            'normalized_brand' => $brand,
            'normalized_model' => $model,
            'normalized_storage' => $storage ?: (string) ($ref->storage ?? ''),
            'estimated_part_cost' => round($partCost, 2),
            'estimated_labor_risk' => $laborRisk,
            'estimated_resale_clean' => round($resalePrice, 2),
            'estimated_parts_value' => round($partsValue, 2),
            'salvageable_parts' => $salvageableParts,
        ];
    }

    private function assertBrandModelMatch(string $brand, string $model): void
    {
        $rules = [
            '/\b(?:redmi|poco|mi\s*\d+)\b/i' => 'Xiaomi',
            '/\bgalaxy\b/i' => 'Samsung',
            '/\bmoto\b/i' => 'Motorola',
            '/\biphone\b/i' => 'Apple',
        ];

        foreach ($rules as $pattern => $expectedBrand) {
            if (preg_match($pattern, $model) && Str::lower($brand) !== Str::lower($expectedBrand)) {
                throw ValidationException::withMessages([
                    'model' => "El modelo \"{$model}\" pertenece a {$expectedBrand}, no a {$brand}. Verifica la marca o el modelo.",
                ]);
            }
        }

        $otherBrands = ['samsung', 'motorola', 'xiaomi', 'apple', 'huawei', 'honor', 'oppo', 'realme', 'zte', 'lg'];
        $brandLower = Str::lower($brand);

        foreach ($otherBrands as $knownBrand) {
            if ($knownBrand !== $brandLower && preg_match('/\b' . preg_quote($knownBrand, '/') . '\b/i', $model)) {
                throw ValidationException::withMessages([
                    'model' => "El modelo \"{$model}\" parece corresponder a otra marca y no coincide con {$brand}.",
                ]);
            }
        }
    }

    private function formatCacheRecord(
        PartPriceCache $record,
        bool $fromCache,
        string $brand,
        string $model,
        string $storage
    ): array {
        return [
            'from_cache' => $fromCache,
            'source' => 'gemini_cache',
            'normalized_brand' => $brand,
            'normalized_model' => $model,
            'normalized_storage' => $storage,
            'estimated_part_cost' => (float) $record->estimated_part_cost,
            'estimated_labor_risk' => (float) $record->estimated_labor_risk,
            'estimated_resale_clean' => (float) $record->estimated_resale_clean,
            'estimated_parts_value' => (float) $record->estimated_parts_value,
            'salvageable_parts' => $record->salvageable_parts ?? [],
        ];
    }

    private function normalizeBrand(string $brand): string
    {
        $clean = Str::lower($this->cleanSpaces($brand));

        $aliases = [
            'xiamo' => 'Xiaomi',
            'xaomi' => 'Xiaomi',
            'xiaom' => 'Xiaomi',
            'xiaomi' => 'Xiaomi',
            'redmi' => 'Xiaomi',
            'poco' => 'Xiaomi',
            'samsumg' => 'Samsung',
            'samsug' => 'Samsung',
            'samsung' => 'Samsung',
            'motorla' => 'Motorola',
            'motrola' => 'Motorola',
            'motorola' => 'Motorola',
            'moto' => 'Motorola',
            'aple' => 'Apple',
            'apple' => 'Apple',
            'iphone' => 'Apple',
            'hawuei' => 'Huawei',
            'huwei' => 'Huawei',
            'huawei' => 'Huawei',
            'honor' => 'Honor',
            'oppo' => 'OPPO',
            'realme' => 'Realme',
            'zte' => 'ZTE',
            'lg' => 'LG',
        ];

        return $aliases[$clean] ?? Str::title($clean);
    }

    private function normalizeModel(string $model): string
    {
        $clean = $this->cleanSpaces($model);

        $replacements = [
            '/\bgalaxi\b/i' => 'Galaxy',
            '/\b(?:iphne|ipone|iphone|phone)\b/i' => 'iPhone',
            '/\bredmi\b/i' => 'Redmi',
            '/\bmoto\s*g(\d+)/i' => 'Moto G$1',
            '/\bnote\s*(\d+)/i' => 'Note $1',
            '/\b5g\b/i' => '5G',
            '/\b4g\b/i' => '4G',
            '/\bpro\b/i' => 'Pro',
            '/\bplus\b/i' => 'Plus',
            '/\bultra\b/i' => 'Ultra',
            '/\blite\b/i' => 'Lite',
        ];

        $normalized = preg_replace(array_keys($replacements), array_values($replacements), $clean);
        $titled = Str::title($normalized ?? $clean);

        return str_replace(['Iphone', '5g', '4g', 'Se'], ['iPhone', '5G', '4G', 'SE'], $titled);
    }

    private function normalizeStorage(string $storage): string
    {
        $clean = Str::upper($this->cleanSpaces($storage));
        if ($clean === '') {
            return '';
        }

        if (preg_match('/^(\d+)\s*(GB|TB)$/i', $clean, $matches)) {
            return $matches[1] . ' ' . Str::upper($matches[2]);
        }

        if (preg_match('/^(\d+)$/', $clean, $matches)) {
            return $matches[1] . ' GB';
        }

        return $clean;
    }

    private function cleanSpaces(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
