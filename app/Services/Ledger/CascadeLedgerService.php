<?php

namespace App\Services\Ledger;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Único punto de implementación del algoritmo de recálculo en cascada
 * usado por los libros contables del sistema (Contabilidad, Diezmo,
 * Ahorro, Almuerzo, Uniforme, Pedido). Reemplaza 13 implementaciones
 * independientes del mismo algoritmo repartidas en 6 controllers — ver
 * docs/specs/consolidacion-cascada-contable.md para el diseño completo.
 *
 * Contrato: la fila identificada por $id YA EXISTE en la tabla del canal
 * (con cualquier valor placeholder en la columna de acumulado, típicamente
 * 0) en el momento en que se llama a recalculateFrom(). El servicio ubica
 * el acumulado de la fila inmediatamente anterior (por fecha, luego por
 * id) y recalcula en cascada esa fila y todas las posteriores, en orden
 * cronológico — el mismo patrón ya validado en producción esta semana
 * (ver corrección de AhorroController, 2026-09-06).
 */
class CascadeLedgerService
{
    public function recalculateFrom(LedgerChannelConfig $config, string $fecha, int $id): void
    {
        $running = $this->findBaseAcumulado($config, $fecha, $id);

        $dateCol = $this->qualifiedColumn($config, $config->dateColumn);
        $idCol = $this->qualifiedColumn($config, $config->idColumn);

        $subsequent = $this->baseQuery($config)
            ->where(function (Builder $q) use ($dateCol, $idCol, $fecha, $id) {
                $q->where($dateCol, '>', $fecha)
                    ->orWhere(function (Builder $q2) use ($dateCol, $idCol, $fecha, $id) {
                        $q2->where($dateCol, '=', $fecha)
                            ->where($idCol, '>=', $id);
                    });
            })
            ->orderBy($dateCol, 'asc')
            ->orderBy($idCol, 'asc')
            ->get();

        foreach ($subsequent as $row) {
            $running = $running + $row->{$config->entradaColumn} - $row->{$config->salidaColumn};
            DB::table($config->table)
                ->where($config->idColumn, $row->{$config->idColumn})
                ->update([$config->acumuladoColumn => $running]);
        }
    }

    private function findBaseAcumulado(LedgerChannelConfig $config, string $fecha, int $id): int
    {
        $dateCol = $this->qualifiedColumn($config, $config->dateColumn);
        $idCol = $this->qualifiedColumn($config, $config->idColumn);
        $acumuladoCol = $this->qualifiedColumn($config, $config->acumuladoColumn);

        $prev = $this->baseQuery($config)
            ->where(function (Builder $q) use ($dateCol, $idCol, $fecha, $id) {
                $q->where($dateCol, '<', $fecha)
                    ->orWhere(function (Builder $q2) use ($dateCol, $idCol, $fecha, $id) {
                        $q2->where($dateCol, '=', $fecha)
                            ->where($idCol, '<', $id);
                    });
            })
            ->orderBy($dateCol, 'desc')
            ->orderBy($idCol, 'desc')
            ->select("{$acumuladoCol} as acumulado")
            ->first();

        return (int) ($prev->acumulado ?? 0);
    }

    private function baseQuery(LedgerChannelConfig $config): Builder
    {
        $query = DB::table($config->table);

        if ($config->joinTable) {
            $query->join(
                $config->joinTable,
                "{$config->table}.{$config->joinLocalKey}",
                '=',
                "{$config->joinTable}.{$config->joinForeignKey}"
            )->select("{$config->table}.*");
        }

        return $query;
    }

    /**
     * Resuelve el nombre de columna calificado con su tabla. La fecha
     * puede vivir en la tabla de asiento join-eada; el resto de columnas
     * (id, entrada, salida, acumulado) siempre viven en la tabla
     * principal del canal.
     */
    private function qualifiedColumn(LedgerChannelConfig $config, string $column): string
    {
        if ($config->joinTable && $column === $config->dateColumn) {
            return "{$config->joinTable}.{$column}";
        }

        return "{$config->table}.{$column}";
    }
}
