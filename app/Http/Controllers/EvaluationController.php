<?php

namespace App\Http\Controllers;

use App\Models\Evaluation;
use App\Services\MarketLookupService;
use App\Services\ProfitCalculatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvaluationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'evaluations' => Evaluation::latest()->take(100)->get(),
            'kpis' => $this->buildKpis(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = Evaluation::query()->latest();

        $verdict = strtoupper((string) $request->query('verdict', 'TODOS'));
        if ($verdict !== '' && $verdict !== 'TODOS') {
            if ($verdict === 'VIABLES') {
                $query->where('verdict', '!=', 'DESCARTAR');
            } else {
                $query->where('verdict', $verdict);
            }
        }

        $lockStatus = (string) $request->query('lock_status', 'TODOS');
        if ($lockStatus !== '' && $lockStatus !== 'TODOS') {
            $query->where('lock_status', $lockStatus);
        }

        $purchaseStatus = strtolower((string) $request->query('purchase_status', 'TODOS'));
        if ($purchaseStatus !== '' && $purchaseStatus !== 'TODOS') {
            $query->where('purchase_status', $purchaseStatus);
        }

        $search = mb_strtolower(trim((string) $request->query('search', '')));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(brand) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(model) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(storage, "")) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(damage_description) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(verdict) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(purchase_status, "")) LIKE ?', [$like]);
            });
        }

        $rows = $query->take(500)->get();
        $filename = 'valuador-movil-evaluaciones-' . now()->format('Y-m-d') . '.csv';

        $lockLabels = [
            'libre' => 'Libre',
            'operador' => 'Operador',
            'cuenta_google_icloud' => 'Cuenta Google / iCloud',
            'reporte_imei' => 'Reporte IMEI',
        ];

        $purchaseLabels = [
            'pendiente' => 'Pendiente',
            'comprado' => 'Comprado',
            'vendido' => 'Vendido',
            'cerrado' => 'Cerrado',
        ];

        return response()->streamDownload(function () use ($rows, $lockLabels, $purchaseLabels) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'ID',
                'Fecha',
                'Marca',
                'Modelo',
                'Almacenamiento',
                'Estado / Bloqueo',
                'Estado compra',
                'Precio pedido (MXN)',
                'Precio pagado (MXN)',
                'Refaccion real (MXN)',
                'Precio venta real (MXN)',
                'Utilidad real (MXN)',
                'Oferta max. (MXN)',
                'Refaccion est. (MXN)',
                'Mano de obra / riesgo (MXN)',
                'Reventa est. (MXN)',
                'Valor piezas (MXN)',
                'Utilidad est. (MXN)',
                'Margen (%)',
                'Veredicto',
                'Riesgo',
                'Dano / Estado fisico',
            ]);

            foreach ($rows as $item) {
                $isQuote = (bool) data_get($item->agent_analysis, 'quote_mode', false)
                    || strtoupper((string) $item->verdict) === 'COTIZAR_OFERTA'
                    || (float) $item->asking_price === 0.0;

                $pStatus = $item->purchase_status ?: 'pendiente';
                $realProfit = null;
                if ($pStatus === 'vendido' && $item->sold_price !== null) {
                    $paid = (float) ($item->paid_price ?? 0);
                    $part = (float) ($item->actual_part_cost ?? 0);
                    $realProfit = round((float) $item->sold_price - ($paid + $part), 2);
                }

                fputcsv($handle, [
                    $item->id,
                    optional($item->created_at)->format('Y-m-d H:i'),
                    $item->brand,
                    $item->model,
                    $item->storage ?: 'N/A',
                    $lockLabels[$item->lock_status] ?? $item->lock_status,
                    $purchaseLabels[$pStatus] ?? $pStatus,
                    $isQuote ? 'Cotizar' : number_format((float) $item->asking_price, 2, '.', ''),
                    $item->paid_price !== null ? number_format((float) $item->paid_price, 2, '.', '') : '',
                    $item->actual_part_cost !== null ? number_format((float) $item->actual_part_cost, 2, '.', '') : '',
                    $item->sold_price !== null ? number_format((float) $item->sold_price, 2, '.', '') : '',
                    $realProfit !== null ? number_format($realProfit, 2, '.', '') : '',
                    number_format((float) $item->max_recommended_offer, 2, '.', ''),
                    number_format((float) $item->estimated_part_cost, 2, '.', ''),
                    number_format((float) $item->estimated_labor_risk, 2, '.', ''),
                    number_format((float) $item->estimated_resale_price, 2, '.', ''),
                    number_format((float) $item->estimated_parts_value, 2, '.', ''),
                    number_format((float) $item->projected_net_profit, 2, '.', ''),
                    number_format((float) $item->projected_margin_pct, 1, '.', ''),
                    $item->verdict,
                    $item->risk_level,
                    $item->damage_description,
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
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
            'purchase_status' => 'pendiente',
            'paid_price' => null,
            'actual_part_cost' => null,
            'sold_price' => null,
            'reception_checklist' => null,
            'reception_notes' => null,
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

    public function updateStatus(Request $request, Evaluation $evaluation): JsonResponse
    {
        $validated = $request->validate([
            'purchase_status' => 'required|in:pendiente,comprado,vendido,cerrado',
            'paid_price' => 'nullable|numeric|min:0',
            'actual_part_cost' => 'nullable|numeric|min:0',
            'sold_price' => 'nullable|numeric|min:0',
        ]);

        $status = $validated['purchase_status'];
        $paidPrice = null;
        $actualPartCost = null;
        $soldPrice = null;

        if ($status === 'comprado') {
            $paidPrice = (isset($validated['paid_price']) && $validated['paid_price'] !== '')
                ? round((float) $validated['paid_price'], 2)
                : ($evaluation->paid_price !== null
                    ? round((float) $evaluation->paid_price, 2)
                    : round((float) $evaluation->max_recommended_offer, 2));

            if (isset($validated['actual_part_cost']) && $validated['actual_part_cost'] !== '') {
                $actualPartCost = round((float) $validated['actual_part_cost'], 2);
            } elseif ($evaluation->actual_part_cost !== null) {
                $actualPartCost = round((float) $evaluation->actual_part_cost, 2);
            }

            if (isset($validated['sold_price']) && $validated['sold_price'] !== '') {
                $soldPrice = round((float) $validated['sold_price'], 2);
            } elseif ($evaluation->sold_price !== null) {
                $soldPrice = round((float) $evaluation->sold_price, 2);
            }
        } elseif ($status === 'vendido') {
            $paidPrice = (isset($validated['paid_price']) && $validated['paid_price'] !== '')
                ? round((float) $validated['paid_price'], 2)
                : ($evaluation->paid_price !== null
                    ? round((float) $evaluation->paid_price, 2)
                    : round((float) $evaluation->max_recommended_offer, 2));

            $actualPartCost = (isset($validated['actual_part_cost']) && $validated['actual_part_cost'] !== '')
                ? round((float) $validated['actual_part_cost'], 2)
                : ($evaluation->actual_part_cost !== null
                    ? round((float) $evaluation->actual_part_cost, 2)
                    : round((float) $evaluation->estimated_part_cost, 2));

            $soldPrice = (isset($validated['sold_price']) && $validated['sold_price'] !== '')
                ? round((float) $validated['sold_price'], 2)
                : ($evaluation->sold_price !== null
                    ? round((float) $evaluation->sold_price, 2)
                    : round((float) $evaluation->estimated_resale_price, 2));
        }

        $evaluation->forceFill([
            'purchase_status' => $status,
            'paid_price' => $paidPrice,
            'actual_part_cost' => $actualPartCost,
            'sold_price' => $soldPrice,
        ])->save();

        $fresh = $evaluation->fresh();

        return response()->json([
            'evaluation' => $fresh,
            'kpis' => $this->buildKpis(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function updateReception(Request $request, Evaluation $evaluation): JsonResponse
    {
        $validated = $request->validate([
            'reception_checklist' => 'nullable|array',
            'reception_checklist.imei_clean' => 'nullable|boolean',
            'reception_checklist.no_account_lock' => 'nullable|boolean',
            'reception_checklist.powers_and_charges' => 'nullable|boolean',
            'reception_checklist.touch_cameras_ok' => 'nullable|boolean',
            'reception_checklist.frame_screws_ok' => 'nullable|boolean',
            'reception_notes' => 'nullable|string|max:1000',
        ]);

        $incoming = $validated['reception_checklist'] ?? [];
        $checklist = [
            'imei_clean' => (bool) ($incoming['imei_clean'] ?? false),
            'no_account_lock' => (bool) ($incoming['no_account_lock'] ?? false),
            'powers_and_charges' => (bool) ($incoming['powers_and_charges'] ?? false),
            'touch_cameras_ok' => (bool) ($incoming['touch_cameras_ok'] ?? false),
            'frame_screws_ok' => (bool) ($incoming['frame_screws_ok'] ?? false),
        ];

        $notes = isset($validated['reception_notes']) && trim($validated['reception_notes']) !== ''
            ? trim($validated['reception_notes'])
            : null;

        $evaluation->forceFill([
            'reception_checklist' => $checklist,
            'reception_notes' => $notes,
        ])->save();

        return response()->json([
            'evaluation' => $evaluation->fresh(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function destroy(Evaluation $evaluation): JsonResponse
    {
        $evaluation->delete();

        return response()->json([
            'deleted' => true,
            'kpis' => $this->buildKpis(),
        ]);
    }

    private function buildKpis(): array
    {
        $all = Evaluation::all();
        $viable = $all->whereIn('verdict', ['COMPRAR_Y_REPARAR', 'COMPRAR_PARA_PIEZAS', 'COTIZAR_OFERTA']);

        $purchasedOrSold = $all->whereIn('purchase_status', ['comprado', 'vendido']);
        $realInvestedSum = round((float) $purchasedOrSold->sum(fn ($e) => (float) ($e->paid_price ?? 0)), 2);
        $realPartCostSum = round((float) $purchasedOrSold->sum(fn ($e) => (float) ($e->actual_part_cost ?? 0)), 2);

        $soldItems = $all->where('purchase_status', 'vendido');
        $soldCount = $soldItems->count();
        $realRevenueSum = round((float) $soldItems->sum(fn ($e) => (float) ($e->sold_price ?? 0)), 2);
        $soldCostBasis = round((float) $soldItems->sum(
            fn ($e) => (float) ($e->paid_price ?? 0) + (float) ($e->actual_part_cost ?? 0)
        ), 2);
        $realNetProfitSum = round($realRevenueSum - $soldCostBasis, 2);
        $realMarginPct = $realRevenueSum > 0
            ? round(($realNetProfitSum / $realRevenueSum) * 100, 1)
            : 0.0;

        return [
            'total_evaluated' => $all->count(),
            'viable_count' => $viable->count(),
            'avg_margin_pct' => round((float) $viable->avg('projected_margin_pct'), 1),
            'potential_profit_sum' => round((float) $viable->sum('projected_net_profit'), 2),
            'sold_count' => $soldCount,
            'real_invested_sum' => $realInvestedSum,
            'real_part_cost_sum' => $realPartCostSum,
            'real_revenue_sum' => $realRevenueSum,
            'real_net_profit_sum' => $realNetProfitSum,
            'real_margin_pct' => $realMarginPct,
        ];
    }
}
