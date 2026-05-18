<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use App\Models\CobroPension;
use App\Models\AbonoPension;
use Carbon\Carbon;

class ChargePensions extends Command
{
    protected $signature = 'pensions:charge';
    protected $description = 'Automatic charging of daily pensions based on diacobro';

    public function handle()
    {
        $today = Carbon::today();
        $dayOfMonth = $today->day;
        
        $pensiones = CobroPension::where('diacobro', $dayOfMonth)
            ->whereHas('residente', function($q) {
                $q->whereIn('estado', ['A', 'E']);
            })
            ->get();

        $count = 0;
        foreach ($pensiones as $cp) {
            // Check if already charged today
            $exists = AbonoPension::where('idcobrospension', $cp->idcobrospension)
                ->where('fechaabono', $today->toDateString())
                ->where('valorinicial', '>', 0)
                ->exists();

            if (!$exists) {
                AbonoPension::create([
                    'valorinicial' => $cp->valorcobro,
                    'fechaabono' => $today->toDateString(),
                    'abono' => 0,
                    'comentario' => 'Cobro Automático Mensual',
                    'idcobrospension' => $cp->idcobrospension
                ]);
                $count++;
            }
        }

        $this->info("Successfully charged $count pensions.");
    }
}
