<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Services\MarketLookupService;
use App\Services\ProfitCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EvaluationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'evaluations' => Evaluation::latest()->take(20)->get(),
            'kpis' => [
                'total_evaluated' => Evaluation::count(),
                'viable_count' => Evaluation::whereIn('verdict', ['COMPRAR_Y_REPARAR', 'COMPRAR_PARA_PIEZAS'])->count(),
                'avg_margin_pct' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->avg('projected_margin_pct'), 1),
                'potential_profit_sum' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->sum('projected_net_profit'), 2),
            ],
        ]);
    }

    public function store(
        Request $request,
        MarketLookupService $marketLookup,
        ProfitCalculatorService $calculator
    ): JsonResponse {
        $validated = $request->validate([
            'brand' => 'required|string|max:60',
            'model' => 'required|string|max:100',
            'storage' => 'nullable|string|max:30',
            'damage_description' => 'required|string|max:500',
            'lock_status' => 'required|in:libre,operador,cuenta_google_icloud,reporte_imei',
            'asking_price' => 'required|numeric|min:0',
        ]);

        $market = $marketLookup->getPrices($validated);
        $numbers = $calculator->calculate($validated, $market);

        $verdict = $numbers['preliminary_verdict'];
        $mode = $numbers['mode'] ?? 'DESCARTAR';
        $isHardLock = in_array($validated['lock_status'], ['cuenta_google_icloud', 'reporte_imei'], true);

        $riskLevel = match ($validated['lock_status']) {
            'reporte_imei', 'cuenta_google_icloud' => 'ALTO',
            'operador' => 'MEDIO',
            default => $market['estimated_labor_risk'] >= 500 ? 'MEDIO' : 'BAJO',
        };

        $summary = match ($verdict) {
            'COMPRAR_Y_REPARAR' => 'Viable para reparar y revender manteniendo el margen objetivo tras descontar refacción y mano de obra.',
            'COMPRAR_PARA_PIEZAS' => 'Conviene más enfocarlo a recuperación de refacciones aprovechables que a reparación completa.',
            default => $isHardLock
                ? 'El precio pedido supera el tope rentable para piezas considerando el bloqueo y el riesgo estimado.'
                : 'El precio pedido supera el tope rentable o deja margen insuficiente frente al riesgo estimado.',
        };

        $maxOfferFormatted = number_format((float) $numbers['max_recommended_offer'], 0);
        $partCostFormatted = number_format((float) $market['estimated_part_cost'], 0);
        $partsValueFormatted = number_format((float) $market['estimated_parts_value'], 0);

        if ($isHardLock || $mode === 'PIEZAS') {
            $negotiationTip = sprintf(
                'Ofrece como máximo $%s MXN considerando valor estimado de piezas de $%s MXN y margen operativo.',
                $maxOfferFormatted,
                $partsValueFormatted
            );
        } else {
            $negotiationTip = sprintf(
                'Ofrece como máximo $%s MXN considerando refacción estimada de $%s MXN y margen operativo.',
                $maxOfferFormatted,
                $partCostFormatted
            );
        }

        $resaleShown = $isHardLock
            ? 0.0
            : $numbers['adjusted_resale_price'];

        $evaluation = Evaluation::create([
            ...$validated,
            'brand' => $market['normalized_brand'] ?? $validated['brand'],
            'model' => $market['normalized_model'] ?? $validated['model'],
            'storage' => $market['normalized_storage'] ?? $validated['storage'],
            'estimated_part_cost' => $market['estimated_part_cost'],
            'estimated_labor_risk' => $market['estimated_labor_risk'],
            'estimated_resale_price' => $resaleShown,
            'estimated_parts_value' => $market['estimated_parts_value'],
            'max_recommended_offer' => $numbers['max_recommended_offer'],
            'projected_net_profit' => $numbers['projected_net_profit'],
            'projected_margin_pct' => $numbers['projected_margin_pct'],
            'verdict' => $verdict,
            'risk_level' => $riskLevel,
            'agent_analysis' => [
                'executive_summary' => $summary,
                'negotiation_tip' => $negotiationTip,
                'salvageable_parts' => $market['salvageable_parts'] ?? [],
                'from_cache' => $market['from_cache'] ?? false,
            ],
        ]);

        return response()->json($evaluation, 201);
    }

    public function destroy(Evaluation $evaluation): JsonResponse
    {
        $evaluation->delete();

        return response()->json([
            'deleted' => true,
            'kpis' => [
                'total_evaluated' => Evaluation::count(),
                'viable_count' => Evaluation::whereIn('verdict', ['COMPRAR_Y_REPARAR', 'COMPRAR_PARA_PIEZAS'])->count(),
                'avg_margin_pct' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->avg('projected_margin_pct'), 1),
                'potential_profit_sum' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->sum('projected_net_profit'), 2),
            ],
        ]);
    }
}
