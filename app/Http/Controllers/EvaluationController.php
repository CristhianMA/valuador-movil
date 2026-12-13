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
            'evaluations' => Evaluation::latest()->take(100)->get(),
            'kpis' => [
                'total_evaluated' => Evaluation::count(),
                'viable_count' => Evaluation::whereIn('verdict', ['COMPRAR_Y_REPARAR', 'COMPRAR_PARA_PIEZAS', 'COTIZAR_OFERTA'])->count(),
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
            'asking_price' => 'nullable|numeric|min:0',
        ]);

        $isQuoteMode = !isset($validated['asking_price']) || $validated['asking_price'] === '' || $validated['asking_price'] === null;
        $askingPrice = $isQuoteMode ? 0.0 : (float) $validated['asking_price'];

        $calcInput = [
            ...$validated,
            'asking_price' => $askingPrice,
        ];

        $market = $marketLookup->getPrices($calcInput);
        $numbers = $calculator->calculate($calcInput, $market);

        $isHardLock = in_array($validated['lock_status'], ['cuenta_google_icloud', 'reporte_imei'], true);
        $mode = $numbers['mode'] ?? 'DESCARTAR';
        $maxOffer = (float) $numbers['max_recommended_offer'];

        if ($isQuoteMode) {
            $verdict = $maxOffer > 0 ? 'COTIZAR_OFERTA' : 'DESCARTAR';
            $baseCost = $maxOffer;
            $resaleBasis = $isHardLock
                ? (float) $market['estimated_parts_value']
                : ($mode === 'PIEZAS' ? (float) $market['estimated_parts_value'] : (float) $numbers['adjusted_resale_price']);
            $repairBasis = ($isHardLock || $mode === 'PIEZAS')
                ? 0.0
                : ((float) $market['estimated_part_cost'] + (float) $market['estimated_labor_risk']);

            $projectedProfit = round($resaleBasis - $baseCost - $repairBasis, 2);
            $projectedMarginPct = $baseCost > 0 ? round(($projectedProfit / $baseCost) * 100, 2) : 0.0;
        } else {
            $verdict = $numbers['preliminary_verdict'];
            $projectedProfit = (float) $numbers['projected_net_profit'];
            $projectedMarginPct = (float) $numbers['projected_margin_pct'];
        }

        $riskLevel = match ($validated['lock_status']) {
            'reporte_imei', 'cuenta_google_icloud' => 'ALTO',
            'operador' => 'MEDIO',
            default => $market['estimated_labor_risk'] >= 500 ? 'MEDIO' : 'BAJO',
        };

        $openingOffer = $maxOffer > 0 ? floor(($maxOffer * 0.8) / 50) * 50 : 0;

        $summary = match ($verdict) {
            'COTIZAR_OFERTA' => $isHardLock || $mode === 'PIEZAS'
                ? 'Modo cotización sin precio pedido: conviene ofertar solo pensando en recuperación de piezas.'
                : 'Modo cotización sin precio pedido: el tope sugerido cubre la refacción, mano de obra y tu margen objetivo.',
            'COMPRAR_Y_REPARAR' => 'Viable para reparar y revender manteniendo el margen objetivo tras descontar refacción y mano de obra.',
            'COMPRAR_PARA_PIEZAS' => 'Conviene más enfocarlo a recuperación de refacciones aprovechables que a reparación completa.',
            default => $isHardLock
                ? 'El precio pedido supera el tope rentable para piezas considerando el bloqueo y el riesgo estimado.'
                : 'El precio pedido supera el tope rentable o deja margen insuficiente frente al riesgo estimado.',
        };

        $maxOfferFormatted = number_format($maxOffer, 0);
        $openingOfferFormatted = number_format($openingOffer, 0);
        $partCostFormatted = number_format((float) $market['estimated_part_cost'], 0);
        $partsValueFormatted = number_format((float) $market['estimated_parts_value'], 0);

        if ($isQuoteMode && $maxOffer > 0) {
            $negotiationTip = sprintf(
                'Arranca ofreciendo alrededor de $%s MXN y no pases de $%s MXN como tope máximo.',
                $openingOfferFormatted,
                $maxOfferFormatted
            );
        } elseif ($isHardLock || $mode === 'PIEZAS') {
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
            'asking_price' => $askingPrice,
            'brand' => $market['normalized_brand'] ?? $validated['brand'],
            'model' => $market['normalized_model'] ?? $validated['model'],
            'storage' => $market['normalized_storage'] ?? $validated['storage'],
            'estimated_part_cost' => $market['estimated_part_cost'],
            'estimated_labor_risk' => $market['estimated_labor_risk'],
            'estimated_resale_price' => $resaleShown,
            'estimated_parts_value' => $market['estimated_parts_value'],
            'max_recommended_offer' => $maxOffer,
            'projected_net_profit' => $projectedProfit,
            'projected_margin_pct' => $projectedMarginPct,
            'verdict' => $verdict,
            'risk_level' => $riskLevel,
            'agent_analysis' => [
                'executive_summary' => $summary,
                'negotiation_tip' => $negotiationTip,
                'salvageable_parts' => $market['salvageable_parts'] ?? [],
                'from_cache' => $market['from_cache'] ?? false,
                'quote_mode' => $isQuoteMode,
                'opening_offer' => $openingOffer,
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
                'viable_count' => Evaluation::whereIn('verdict', ['COMPRAR_Y_REPARAR', 'COMPRAR_PARA_PIEZAS', 'COTIZAR_OFERTA'])->count(),
                'avg_margin_pct' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->avg('projected_margin_pct'), 1),
                'potential_profit_sum' => round((float) Evaluation::where('verdict', '!=', 'DESCARTAR')->sum('projected_net_profit'), 2),
            ],
        ]);
    }
}
