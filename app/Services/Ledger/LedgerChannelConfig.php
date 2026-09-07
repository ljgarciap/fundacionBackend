<?php

namespace App\Services\Ledger;

/**
 * Describe cómo vive un canal/libro contable en el esquema legado: en qué
 * tabla, con qué columnas, y opcionalmente en qué tabla de "asiento" vive
 * la fecha real cuando el canal la resuelve por join (Externa, Ahorro,
 * Roca, Jorec, Diezmo) en vez de tenerla en su propia tabla (Colombia,
 * Colpatria, EfectivoRobert).
 *
 * Ver docs/specs/consolidacion-cascada-contable.md.
 */
final class LedgerChannelConfig
{
    public function __construct(
        public readonly string $table,
        public readonly string $idColumn,
        public readonly string $dateColumn,
        public readonly string $entradaColumn = 'valorentrada',
        public readonly string $salidaColumn = 'valorsalida',
        public readonly string $acumuladoColumn = 'acumulado',
        public readonly ?string $joinTable = null,
        public readonly ?string $joinLocalKey = null,
        public readonly ?string $joinForeignKey = null,
    ) {
    }
}
