<?php

namespace App\Services;

class ProfitCalculatorService
{
    public function calculate(array $input, array $market): array
    {
        $askingPrice = (float) $input['asking_price'];
        $lockStatus = $input['lock_status'];

        $partCost = (float) $market['estimated_part_cost'];
        $laborRisk = (float) $market['estimated_labor_risk'];
        $resaleClean = (float) $market['estimated_resale_clean'];
        $partsValue = (float) $market['estimated_parts_value'];

        $adjustedResale = match ($lockStatus) {
            'libre' => $resaleClean,
            'operador' => round($resaleClean * 0.75, 2),
            default => 0.0,
        };

        $targetMarginRate = 0.32;
        $minProfitMxn = 600.0;

        if (in_array($lockStatus, ['cuenta_google_icloud', 'reporte_imei'], true)) {
            $netRecoverable = round($partsValue * 0.65, 2);
            $maxOffer = max(0, round(($netRecoverable / (1 + $targetMarginRate)), 2));
            $projectedProfit = round($netRecoverable - $askingPrice, 2);
            $marginPct = $askingPrice > 0 ? round(($projectedProfit / $askingPrice) * 100, 2) : 0.0;

            $verdict = ($askingPrice <= $maxOffer && $projectedProfit >= 350)
                ? 'COMPRAR_PARA_PIEZAS'
                : 'DESCARTAR';

            return [
                'mode' => 'PIEZAS',
                'adjusted_resale_price' => 0.0,
                'total_repair_cost' => 0.0,
                'max_recommended_offer' => $maxOffer,
                'projected_net_profit' => $projectedProfit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => $verdict,
            ];
        }

        $totalRepairCost = round($partCost + $laborRisk, 2);
        $maxInvestAllowed = min(
            $adjustedResale / (1 + $targetMarginRate),
            $adjustedResale - $minProfitMxn
        );
        $maxOfferRepair = max(0, round($maxInvestAllowed - $totalRepairCost, 2));

        $netRecoverableParts = round($partsValue * 0.65, 2);
        $maxOfferParts = max(0, round($netRecoverableParts / (1 + $targetMarginRate), 2));

        if ($askingPrice <= $maxOfferRepair) {
            $totalInvest = $askingPrice + $totalRepairCost;
            $profit = round($adjustedResale - $totalInvest, 2);
            $marginPct = $totalInvest > 0 ? round(($profit / $totalInvest) * 100, 2) : 0.0;

            return [
                'mode' => 'REPARAR',
                'adjusted_resale_price' => $adjustedResale,
                'total_repair_cost' => $totalRepairCost,
                'max_recommended_offer' => $maxOfferRepair,
                'projected_net_profit' => $profit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => 'COMPRAR_Y_REPARAR',
            ];
        }

        if ($askingPrice <= $maxOfferParts) {
            $profit = round($netRecoverableParts - $askingPrice, 2);
            $marginPct = $askingPrice > 0 ? round(($profit / $askingPrice) * 100, 2) : 0.0;

            return [
                'mode' => 'PIEZAS',
                'adjusted_resale_price' => $adjustedResale,
                'total_repair_cost' => $totalRepairCost,
                'max_recommended_offer' => $maxOfferParts,
                'projected_net_profit' => $profit,
                'projected_margin_pct' => $marginPct,
                'preliminary_verdict' => 'COMPRAR_PARA_PIEZAS',
            ];
        }

        $totalInvest = $askingPrice + $totalRepairCost;
        $profit = round($adjustedResale - $totalInvest, 2);
        $marginPct = $totalInvest > 0 ? round(($profit / $totalInvest) * 100, 2) : 0.0;

        return [
            'mode' => 'DESCARTAR',
            'adjusted_resale_price' => $adjustedResale,
            'total_repair_cost' => $totalRepairCost,
            'max_recommended_offer' => max($maxOfferRepair, $maxOfferParts),
            'projected_net_profit' => $profit,
            'projected_margin_pct' => $marginPct,
            'preliminary_verdict' => 'DESCARTAR',
        ];
    }
}
