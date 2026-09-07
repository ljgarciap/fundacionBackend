<?php

namespace App\Services\Ledger;

use InvalidArgumentException;

/**
 * Registro central de los 8 canales/libros contables conocidos del
 * sistema. Antes de este servicio, cada controller (Contabilidad, Diezmo,
 * Almuerzo, Uniforme, Pedido) construía su propio mapeo de tabla/columnas
 * a mano — 13 implementaciones distintas del mismo algoritmo, 3 de ellas
 * duplicadas palabra por palabra entre ContabilidadController y
 * DiezmoController (colombia/colpatria/efectivo). Ver
 * docs/specs/consolidacion-cascada-contable.md para el detalle completo
 * del hallazgo.
 */
final class LedgerChannel
{
    public static function config(string $name): LedgerChannelConfig
    {
        return match ($name) {
            'colombia' => new LedgerChannelConfig(
                table: 'colombia',
                idColumn: 'idcolombia',
                dateColumn: 'fecha',
            ),
            'colpatria' => new LedgerChannelConfig(
                table: 'colpatria',
                idColumn: 'idcolpatria',
                dateColumn: 'fecha',
            ),
            'efectivo' => new LedgerChannelConfig(
                table: 'efectivorobert',
                idColumn: 'idefectivorobert',
                dateColumn: 'fecha',
            ),
            'externa' => new LedgerChannelConfig(
                table: 'externa',
                idColumn: 'idexterna',
                dateColumn: 'fecha',
                joinTable: 'asientosex',
                joinLocalKey: 'idasientosex',
                joinForeignKey: 'idasientosex',
            ),
            'ahorro' => new LedgerChannelConfig(
                table: 'ahorro',
                idColumn: 'idahorro',
                dateColumn: 'fecha',
                joinTable: 'asientosahorro',
                joinLocalKey: 'idasientosahorro',
                joinForeignKey: 'idasientosahorro',
            ),
            'roca' => new LedgerChannelConfig(
                table: 'roca',
                idColumn: 'idroca',
                dateColumn: 'fecha',
                joinTable: 'asientos',
                joinLocalKey: 'idasientos',
                joinForeignKey: 'idasientos',
            ),
            'jorec' => new LedgerChannelConfig(
                table: 'jorec',
                idColumn: 'idjorec',
                dateColumn: 'fecha',
                joinTable: 'asientos',
                joinLocalKey: 'idasientos',
                joinForeignKey: 'idasientos',
            ),
            'diezmo' => new LedgerChannelConfig(
                table: 'diezmos',
                idColumn: 'iddiezmos',
                dateColumn: 'fecha',
                joinTable: 'asientos',
                joinLocalKey: 'idasientos',
                joinForeignKey: 'idasientos',
            ),
            default => throw new InvalidArgumentException(
                "Canal contable desconocido: \"{$name}\". Canales válidos: ".
                'colombia, colpatria, efectivo, externa, ahorro, roca, jorec, diezmo.'
            ),
        };
    }
}
