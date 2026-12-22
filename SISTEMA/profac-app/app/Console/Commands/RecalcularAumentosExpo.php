<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RecalcularAumentosExpo extends Command
{
    protected $signature = 'expo:aumentos-recalcular
        {--apply : Reemplaza los movimientos Expo incluidos en el plan}
        {--user-id= : Usuario que quedará registrado en los movimientos nuevos}
        {--exclude-cai=000-001-01-00044763 : CAI que debe permanecer intacto}';

    protected $description = 'Recalcula al 10% del cargo CxC solo facturas con aumento Expo activo';

    public function handle(): int
    {
        $excludeCai = trim((string) $this->option('exclude-cai'));
        if ($excludeCai === '') {
            throw new RuntimeException('Debe indicar el CAI que se excluirá del recálculo.');
        }

        if (!$this->option('apply')) {
            $plan = $this->construirPlan($excludeCai, false);
            $this->mostrarPlan($plan);
            $this->comment('Dry-run: no se modificó ningún dato. Use --apply --user-id=<ID> para ejecutar.');

            return self::SUCCESS;
        }

        $usuarioId = filter_var($this->option('user-id'), FILTER_VALIDATE_INT);
        if (!$usuarioId || $usuarioId < 1 || !DB::table('users')->where('id', $usuarioId)->exists()) {
            throw new RuntimeException('Para aplicar el recálculo indique un --user-id existente.');
        }

        $plan = DB::transaction(function () use ($excludeCai, $usuarioId): array {
            $plan = $this->construirPlan($excludeCai, true);
            $this->aplicarPlan($plan, (int) $usuarioId);

            return $plan;
        }, 3);

        $this->mostrarPlan($plan);
        $this->info('Movimientos Expo reemplazados y verificados correctamente.');

        return self::SUCCESS;
    }

    private function construirPlan(string $excludeCai, bool $lock): array
    {
        $excludedInvoiceRows = DB::table('factura')
            ->where('cai', $excludeCai)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get(['id', 'cai']);
        if ($excludedInvoiceRows->count() !== 1) {
            throw new RuntimeException("Se esperaba una factura con CAI {$excludeCai}; se encontraron {$excludedInvoiceRows->count()}.");
        }
        $excludedInvoiceId = (int) $excludedInvoiceRows->first()->id;

        $excludedAccountQuery = DB::table('aplicacion_pagos')
            ->where('factura_id', $excludedInvoiceId)
            ->where('estado', 1);
        if ($lock) {
            $excludedAccountQuery->lockForUpdate();
        }
        $excludedAccount = $excludedAccountQuery->first([
            'id', 'movimiento_suma', 'movimiento_resta', 'saldo', 'credito_abonos', 'estado_cerrado',
        ]);
        if (!$excludedAccount) {
            throw new RuntimeException("La factura excluida {$excludeCai} no tiene una cuenta CxC activa.");
        }

        $linksQuery = DB::table('expo_cotizacion_aumento as eca')
            ->join('expo_cotizacion as ec', 'ec.id', '=', 'eca.expo_cotizacion_id')
            ->leftJoin('otros_movimientos as om', 'om.id', '=', 'eca.otros_movimientos_id')
            ->leftJoin('factura as f', 'f.id', '=', 'eca.factura_id')
            ->leftJoin('aplicacion_pagos as ap', 'ap.id', '=', 'om.aplicacion_pagos_id')
            ->whereNull('eca.disminucion_movimiento_id')
            ->orderBy('eca.id');
        if ($lock) {
            $linksQuery->lockForUpdate();
        }
        $links = $linksQuery->get([
            'eca.id as link_id',
            'eca.expo_cotizacion_id',
            'ec.cotizacion_id',
            'eca.otros_movimientos_id',
            'eca.factura_id',
            'eca.monto',
            'eca.disminucion_movimiento_id',
            'om.aplicacion_pagos_id',
            'om.factura_id as movimiento_factura_id',
            'om.monto as movimiento_monto',
            'om.estado as movimiento_estado',
            'om.tipo_movimiento',
            'f.cai',
            'f.estado_venta_id',
            'ap.factura_id as cuenta_factura_id',
            'ap.estado as cuenta_estado',
        ]);

        foreach ($links as $link) {
            if (
                $link->otros_movimientos_id === null
                || $link->aplicacion_pagos_id === null
                || (int) $link->movimiento_estado !== 1
                || (int) $link->tipo_movimiento !== 1
                || (int) $link->factura_id !== (int) $link->movimiento_factura_id
                || (int) $link->factura_id !== (int) $link->cuenta_factura_id
                || (int) $link->cuenta_estado !== 1
                || (int) $link->estado_venta_id !== 1
                || abs((float) $link->monto - (float) $link->movimiento_monto) > 0.01
            ) {
                throw new RuntimeException("El vínculo Expo {$link->link_id} no coincide con su movimiento o cuenta activa.");
            }
        }

        $preserved = $links->filter(
            fn ($link) => (string) $link->cai === $excludeCai
        )->values();
        $replace = $links->reject(
            fn ($link) => (string) $link->cai === $excludeCai
        )->values();

        $duplicateInvoices = $replace->groupBy('factura_id')->filter(fn ($rows) => $rows->count() > 1);
        if ($duplicateInvoices->isNotEmpty()) {
            throw new RuntimeException(
                'Hay varias liquidaciones Expo activas para la misma factura; requieren revisión antes de cobrar 10% una sola vez.'
            );
        }

        $invoiceIds = $replace->pluck('factura_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $accountsQuery = DB::table('aplicacion_pagos')
            ->whereIn('factura_id', $invoiceIds)
            ->where('estado', 1)
            ->orderByDesc('id');
        if ($lock) {
            $accountsQuery->lockForUpdate();
        }
        $accounts = $accountsQuery->get([
            'id', 'factura_id', 'total_factura_cargo',
            'movimiento_suma', 'movimiento_resta', 'saldo', 'estado',
        ]);
        $accountsByInvoice = $accounts->groupBy('factura_id');

        $accountByInvoice = [];
        foreach ($invoiceIds as $invoiceId) {
            $invoiceAccounts = $accountsByInvoice->get($invoiceId, collect());
            if ($invoiceAccounts->count() !== 1) {
                throw new RuntimeException("Se esperaba una cuenta CxC activa para la factura {$invoiceId}.");
            }
            $accountByInvoice[$invoiceId] = $invoiceAccounts->first();
        }

        $oldByAccount = [];
        $newByAccount = [];
        $newByInvoice = [];
        $newByQuote = [];
        $targetTotal = 0.0;
        foreach ($replace as $link) {
            $invoiceId = (int) $link->factura_id;
            $account = $accountByInvoice[$invoiceId];
            if ((int) $link->aplicacion_pagos_id !== (int) $account->id) {
                throw new RuntimeException("El movimiento Expo de la factura {$invoiceId} no apunta a su cuenta CxC activa.");
            }

            $accountId = (int) $account->id;
            $oldByAccount[$accountId] = round(($oldByAccount[$accountId] ?? 0) + (float) $link->monto, 2);
            $newAmount = round((float) $account->total_factura_cargo * 0.10, 2);
            if ($newAmount <= 0) {
                throw new RuntimeException("La factura {$invoiceId} tiene un cargo CxC inválido para aplicar el 10%.");
            }
            $newByInvoice[$invoiceId] = $newAmount;
            $newByAccount[$accountId] = $newAmount;
            $newByQuote[(int) $link->expo_cotizacion_id] =
                round(($newByQuote[(int) $link->expo_cotizacion_id] ?? 0) + $newAmount, 2);
            $targetTotal += $newAmount;
        }
        $targetTotal = round($targetTotal, 2);

        $finalAccounts = [];
        foreach ($accountByInvoice as $invoiceId => $account) {
            $accountId = (int) $account->id;
            $oldAmount = (float) ($oldByAccount[$accountId] ?? 0);
            $newAmount = (float) ($newByAccount[$accountId] ?? 0);
            if ((float) $account->movimiento_suma + 0.01 < $oldAmount) {
                throw new RuntimeException("No hay Extras suficientes para reemplazar los movimientos de la factura {$invoiceId}.");
            }

            $movementSum = round((float) $account->movimiento_suma - $oldAmount + $newAmount, 2);
            $balance = round((float) $account->saldo - $oldAmount + $newAmount, 2);
            if ($movementSum < -0.01 || $balance < -0.01) {
                throw new RuntimeException("El recálculo dejaría un saldo negativo en la factura {$invoiceId}.");
            }
            $finalAccounts[$accountId] = [
                'factura_id' => (int) $invoiceId,
                'old_amount' => round($oldAmount, 2),
                'new_amount' => round($newAmount, 2),
                'movimiento_suma' => $movementSum,
                'movimiento_resta' => (float) $account->movimiento_resta,
                'saldo' => $balance,
            ];
        }

        $quoteTotals = [];
        foreach ($links as $link) {
            $quoteId = (int) $link->expo_cotizacion_id;
            $amount = (string) $link->cai === $excludeCai
                ? (float) $link->monto
                : (float) ($newByInvoice[(int) $link->factura_id] ?? 0);
            $quoteTotals[$quoteId] = round(($quoteTotals[$quoteId] ?? 0) + $amount, 2);
        }

        $movementIds = $replace->pluck('otros_movimientos_id')->map(fn ($id) => (int) $id)->all();
        if (count($movementIds) !== count(array_unique($movementIds))) {
            throw new RuntimeException('Un movimiento está asociado a más de un vínculo Expo.');
        }
        if (
            $movementIds
            && DB::table('expo_cotizacion_aumento')->whereIn('otros_movimientos_id', $movementIds)->count() !== count($movementIds)
        ) {
            throw new RuntimeException('Hay referencias adicionales a movimientos que se intentan reemplazar.');
        }

        return [
            'exclude_cai' => $excludeCai,
            'excluded_invoice_id' => $excludedInvoiceId,
            'excluded_account' => $excludedAccount,
            'links' => $links,
            'preserved' => $preserved,
            'replace' => $replace,
            'account_by_invoice' => $accountByInvoice,
            'final_accounts' => $finalAccounts,
            'new_by_invoice' => $newByInvoice,
            'quote_totals' => $quoteTotals,
            'movement_ids' => $movementIds,
            'old_link_ids' => $replace->pluck('link_id')->map(fn ($id) => (int) $id)->all(),
            'old_total' => round((float) $replace->sum('monto'), 2),
            'new_total' => $targetTotal,
        ];
    }

    private function aplicarPlan(array $plan, int $usuarioId): void
    {
        $replaceCount = $plan['replace']->count();
        if ($replaceCount === 0) {
            return;
        }

        $deletedLinks = DB::table('expo_cotizacion_aumento')->whereIn('id', $plan['old_link_ids'])->delete();
        if ($deletedLinks !== $replaceCount) {
            throw new RuntimeException('No se pudieron eliminar todos los vínculos Expo anteriores.');
        }
        $deletedMovements = DB::table('otros_movimientos')->whereIn('id', $plan['movement_ids'])->delete();
        if ($deletedMovements !== $replaceCount) {
            throw new RuntimeException('No se pudieron eliminar todos los movimientos Expo anteriores.');
        }

        foreach ($plan['final_accounts'] as $accountId => $account) {
            DB::table('aplicacion_pagos')->where('id', $accountId)->update([
                'movimiento_suma' => $account['movimiento_suma'],
                'saldo' => $account['saldo'],
                'ultimo_usr_actualizo' => $usuarioId,
                'updated_at' => now(),
            ]);
        }

        $now = now();
        foreach ($plan['replace'] as $link) {
            $invoiceId = (int) $link->factura_id;
            $quoteId = (int) $link->expo_cotizacion_id;
            $amount = (float) $plan['new_by_invoice'][$invoiceId];
            $comment = "Aumento Expo del 10% sobre el Total de la Factura por Incumplimiento al no llevarse los productos. Oferta #{$quoteId}.";
            $movementId = DB::table('otros_movimientos')->insertGetId([
                'aplicacion_pagos_id' => (int) $plan['account_by_invoice'][$invoiceId]->id,
                'factura_id' => $invoiceId,
                'monto' => $amount,
                'comentario' => $comment,
                'usr_registro' => $usuarioId,
                'estado' => 1,
                'tipo_movimiento' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('expo_cotizacion_aumento')->insert([
                'expo_cotizacion_id' => $quoteId,
                'otros_movimientos_id' => $movementId,
                'factura_id' => $invoiceId,
                'monto' => $amount,
                'created_at' => $now,
            ]);
        }

        foreach ($plan['quote_totals'] as $quoteId => $amount) {
            DB::table('expo_cotizacion')->where('id', $quoteId)->update([
                'aumento_calculado' => $amount,
                'aumento_aplicado' => $amount,
            ]);
        }

        $newLinks = DB::table('expo_cotizacion_aumento as eca')
            ->whereIn('eca.expo_cotizacion_id', $plan['links']->pluck('expo_cotizacion_id')->unique()->all())
            ->where('eca.factura_id', '<>', $plan['excluded_invoice_id'])
            ->get(['eca.factura_id', 'eca.monto', 'eca.disminucion_movimiento_id']);
        if (
            $newLinks->count() !== $replaceCount
            || abs((float) $newLinks->sum('monto') - $plan['new_total']) > 0.01
            || $newLinks->contains(fn ($link) => $link->disminucion_movimiento_id !== null)
        ) {
            throw new RuntimeException('La verificación de los nuevos vínculos Expo no coincide con el plan.');
        }

        foreach ($plan['final_accounts'] as $accountId => $expected) {
            $actual = DB::table('aplicacion_pagos')->where('id', $accountId)
                ->first(['movimiento_suma', 'movimiento_resta', 'saldo']);
            foreach (['movimiento_suma', 'movimiento_resta', 'saldo'] as $field) {
                if (abs((float) $actual->$field - (float) $expected[$field]) > 0.01) {
                    throw new RuntimeException("La verificación CxC falló para la cuenta {$accountId}.");
                }
            }
        }

        $excludedAfter = DB::table('aplicacion_pagos')->where('id', $plan['excluded_account']->id)
            ->first(['movimiento_suma', 'movimiento_resta', 'saldo', 'credito_abonos', 'estado_cerrado']);
        foreach (['movimiento_suma', 'movimiento_resta', 'saldo', 'credito_abonos', 'estado_cerrado'] as $field) {
            if ((string) $plan['excluded_account']->$field !== (string) $excludedAfter->$field) {
                throw new RuntimeException('La cuenta CxC excluida cambió durante el recálculo.');
            }
        }

        $preservedIds = $plan['preserved']->pluck('link_id')->map(fn ($id) => (int) $id)->all();
        if (
            $preservedIds
            && DB::table('expo_cotizacion_aumento')->whereIn('id', $preservedIds)->count() !== count($preservedIds)
        ) {
            throw new RuntimeException('Los vínculos de la factura excluida no permanecieron intactos.');
        }
    }

    private function mostrarPlan(array $plan): void
    {
        $this->table(
            ['Concepto', 'Valor'],
            [
                ['Vínculos Expo activos encontrados', $plan['links']->count()],
                ['Facturas con movimientos a reemplazar', $plan['replace']->pluck('factura_id')->unique()->count()],
                ['Movimientos anteriores', $plan['replace']->count()],
                ['Total anterior', 'L ' . number_format($plan['old_total'], 2)],
                ['Total nuevo al 10% del cargo CxC', 'L ' . number_format($plan['new_total'], 2)],
                ['Variación neta', 'L ' . number_format($plan['new_total'] - $plan['old_total'], 2)],
                ['Factura excluida (' . $plan['exclude_cai'] . ')', $plan['preserved']->count() . ' vínculo(s) sin cambios'],
            ]
        );

        $sample = $plan['replace']->first(fn ($link) => (string) $link->cai === '000-001-01-00045408');
        if ($sample) {
            $account = $plan['account_by_invoice'][(int) $sample->factura_id] ?? null;
            $amount = $account ? round((float) $account->total_factura_cargo * 0.10, 2) : 0;
            $this->line('Factura 45408: cargo CxC L ' . number_format((float) ($account->total_factura_cargo ?? 0), 2)
                . ' → Extra L ' . number_format($amount, 2) . '.');
        }
    }
}
