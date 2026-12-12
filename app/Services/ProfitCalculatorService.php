<?php

namespace App\Services;

class ProfitCalculatorService
{
    public function calculate(array $input, array $market): array
    {
        $askingPrice = (float) $input['asking_price'];
        $lockStatus = (string) $input['lock_status'];

        $partCost = (float) $market['estimated_part_cost'];
        $laborRisk = (float) $market['estimated_labor_risk'];
        $resaleClean = (float) $market['estimated_resale_clean'];
        $partsValue = (float) $market['estimated_parts_value'];

        $targetMarginRate = 0.32;
        $minRepairProfitMxn = 600.0;
        $minPartsProfitMxn = 350.0;

        $adjustedResale = match ($lockStatus) {
            'libre' => $resaleClean,
            'operador' => round($resaleClean * 0.75, 2),
            default => 0.0,
        };

        // Equipos bloqueados por cuenta o reporte IMEI: solo evaluar como piezas con factor por tipo de bloqueo
        if (in_array($lockStatus, ['cuenta_google_icloud', 'reporte_imei'], true)) {
            $partsRecoveryFactor = $lockStatus === 'reporte_imei' ? 0.55 : 0.65;
            $requiredPartsProfit = $lockStatus === 'reporte_imei' ? 450.0 : $minPartsProfitMxn;

            $netRecoverable = round($partsValue * $partsRecoveryFactor, 2);
            $maxOfferByMargin = $netRecoverable / (1 + $targetMarginRate);
            $maxOfferByProfit = $netRecoverable - $requiredPartsProfit;
            $maxOffer = max(0.0, round(min($maxOfferByMargin, $maxOfferByProfit), 2));

            $projectedProfit = round($netRecoverable - $askingPrice, 2);
            $marginPct = $askingPrice > 0 ? round(($projectedProfit / $askingPrice) * 100, 2) : 0.0;

            $verdict = ($askingPrice <= $maxOffer && $projectedProfit >= $requiredPartsProfit)
                ? 'COMPRAR_PARA_PIEZAS'
                : 'DESCARTAR';

            return [
                'mode' => $verdict === 'DESCARTAR' ? 'DESCARTAR' : 'PIEZAS',
                'adjusted_resale_price' => 0.0,
                'total_repair_cost' => 0.0,
                'max_recommended_offer' => $maxOffer,
                'projected_net_profit' => $projectedProfit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => $verdict,
            ];
        }

        // Evaluación para reparación y reventa (libre u operador)
        $totalRepairCost = round($partCost + $laborRisk, 2);
        $maxInvestAllowed = min(
            $adjustedResale / (1 + $targetMarginRate),
            $adjustedResale - $minRepairProfitMxn
        );
        $maxOfferRepair = max(0.0, round($maxInvestAllowed - $totalRepairCost, 2));

        // Evaluación alternativa como piezas
        $netRecoverableParts = round($partsValue * 0.65, 2);
        $maxOfferParts = max(0.0, round(min(
            $netRecoverableParts / (1 + $targetMarginRate),
            $netRecoverableParts - $minPartsProfitMxn
        ), 2));

        $totalInvestRepair = $askingPrice + $totalRepairCost;
        $repairProfit = round($adjustedResale - $totalInvestRepair, 2);

        if ($askingPrice <= $maxOfferRepair && $repairProfit >= $minRepairProfitMxn) {
            $marginPct = $totalInvestRepair > 0 ? round(($repairProfit / $totalInvestRepair) * 100, 2) : 0.0;

            return [
                'mode' => 'REPARAR',
                'adjusted_resale_price' => $adjustedResale,
                'total_repair_cost' => $totalRepairCost,
                'max_recommended_offer' => $maxOfferRepair,
                'projected_net_profit' => $repairProfit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => 'COMPRAR_Y_REPARAR',
            ];
        }

        $partsProfit = round($netRecoverableParts - $askingPrice, 2);

        if ($askingPrice <= $maxOfferParts && $partsProfit >= $minPartsProfitMxn) {
            $marginPct = $askingPrice > 0 ? round(($partsProfit / $askingPrice) * 100, 2) : 0.0;

            return [
                'mode' => 'PIEZAS',
                'adjusted_resale_price' => $adjustedResale,
                'total_repair_cost' => $totalRepairCost,
                'max_recommended_offer' => $maxOfferParts,
                'projected_net_profit' => $partsProfit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => 'COMPRAR_PARA_PIEZAS',
            ];
        }

        // Caso DESCARTAR: reportamos la utilidad de reparación (si aplica) y el tope de oferta más realista
        $fallbackMaxOffer = $maxOfferRepair > 0 ? $maxOfferRepair : $maxOfferParts;
        $marginPct = $totalInvestRepair > 0 ? round(($repairProfit / $totalInvestRepair) * 100, 2) : 0.0;

        return [
            'mode' => 'DESCARTAR',
            'adjusted_resale_price' => $adjustedResale,
            'total_repair_cost' => $totalRepairCost,
            'max_recommended_offer' => $fallbackMaxOffer,
            'projected_net_profit' => $repairProfit,
            'projected_margin_pct' => $marginPct,
            'preliminary_verdict' => 'DESCARTAR',
        ];
    }
}
