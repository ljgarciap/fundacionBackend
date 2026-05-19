<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Residente;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Picqer\Barcode\BarcodeGeneratorPNG;
use OpenApi\Attributes as OA;

class FormatosController extends Controller
{
    #[OA\Get(
        path: "/api/formatos/ingreso/{id}",
        summary: "Generar PDF de formulario de ingreso",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "PDF del formulario")]
    )]
    public function formularioIngreso($id)
    {
        $residente = Residente::with(['acudientes', 'historial', 'historialMedico'])->findOrFail($id);
        
        // Determinar entidad según un campo o por defecto (en el legado se pasaba por request o se asumía)
        // Por ahora usaremos un parámetro o el campo 'nomfund' si existe (añadirlo al modelo si es necesario)
        $entidad = $residente->nomfund ?? 'JEMR'; // JEMR o JOREC
        
        $data = [
            'res' => $residente,
            'acudiente' => $residente->acudientes->first(),
            'historial' => $residente->historial,
            'medico' => $residente->historialMedico,
            'entidad' => $entidad
        ];

        $pdf = Pdf::loadView('pdf.formulario_ingreso', $data);
        return $pdf->stream("Formulario_Ingreso_{$residente->documentor}.pdf");
    }

    #[OA\Get(
        path: "/api/formatos/carnet/{id}",
        summary: "Generar PDF de carnet con código de barras",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        parameters: [new OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))],
        responses: [new OA\Response(response: "200", description: "PDF del carnet")]
    )]
    public function carnet($id)
    {
        $residente = Residente::with(['acudientes', 'historial'])->findOrFail($id);
        
        $generator = new BarcodeGeneratorPNG();
        $barcode = base64_encode($generator->getBarcode($residente->documentor, $generator::TYPE_CODE_128));

        $data = [
            'res' => $residente,
            'acudiente' => $residente->acudientes->first(),
            'barcode' => $barcode,
            'entidad' => $residente->nomfund ?? 'JEMR'
        ];

        $pdf = Pdf::loadView('pdf.carnet', $data)->setPaper('letter', 'portrait');
        return $pdf->stream("Carnet_{$residente->documentor}.pdf");
    }

    #[OA\Get(
        path: "/api/formatos/residentes/reporte",
        summary: "Generar PDF del listado de residentes activos o inactivos",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "estado", in: "query", required: true, schema: new OA\Schema(type: "string"))
        ],
        responses: [new OA\Response(response: "200", description: "PDF del reporte")]
    )]
    public function listaResidentesReporte(\Illuminate\Http\Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $estado = $request->query('estado', 'A');
        
        if ($estado === 'A') {
            $residentes = Residente::with(['acudientes', 'historial'])
                ->whereIn('estado', ['A', 'E'])
                ->orderBy('nombresr')
                ->get();
            $titulo = 'Listado de Residentes Activos';
        } else {
            $residentes = Residente::with(['acudientes', 'historial'])
                ->where('estado', 'I')
                ->orderBy('nombresr')
                ->get();
            $titulo = 'Listado de Residentes Inactivos';
        }

        $items = $residentes->map(function($r) {
            $acudiente = $r->acudientes->first();
            return [
                'nombre' => "{$r->nombresr} {$r->apellidosr}",
                'ingreso' => $r->historial ? ($r->historial->fechaingreso ?? 'N/A') : 'N/A',
                'residente_tel' => $r->celular ?? 'N/A',
                'acudiente_tel' => $acudiente ? ($acudiente->telefono ?? 'N/A') : 'N/A',
                'codigo' => $r->codigo ?? $r->documentor
            ];
        });

        $firstResident = $residentes->first();
        $fechaCodigo = $firstResident->fechacodigo ?? now()->format('Y-m-d');
        $entidad = ($firstResident && $firstResident->nomfund) ? $firstResident->nomfund : 'JEMR';

        $data = [
            'items' => $items,
            'titulo' => $titulo,
            'fecha_codigo' => $fechaCodigo,
            'entidad' => $entidad
        ];

        $pdf = Pdf::loadView('pdf.lista_residentes', $data)->setPaper('letter', 'portrait');
        return $pdf->stream("Reporte_Residentes_" . ($estado === 'A' ? 'Activos' : 'Inactivos') . ".pdf");
    }

    #[OA\Get(
        path: "/api/formatos/carnet/multiple",
        summary: "Generar PDF de carnets múltiples con código de barras",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        parameters: [
            new OA\Parameter(name: "ids", in: "query", required: true, schema: new OA\Schema(type: "string"))
        ],
        responses: [new OA\Response(response: "200", description: "PDF de los carnets")]
    )]
    public function carnetsMultiple(\Illuminate\Http\Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $idsString = $request->query('ids', '');
        if (empty($idsString)) {
            abort(400, 'Debe especificar al menos un ID de residente.');
        }

        $idArray = explode(',', $idsString);
        $residentes = Residente::with(['acudientes', 'historial'])
            ->whereIn('idresidentes', $idArray)
            ->orderBy('nombresr')
            ->get();

        if ($residentes->isEmpty()) {
            abort(404, 'No se encontraron residentes con los IDs provistos.');
        }

        $generator = new BarcodeGeneratorPNG();
        
        $items = $residentes->map(function($r) use ($generator) {
            return [
                'res' => $r,
                'acudiente' => $r->acudientes->first(),
                'barcode' => base64_encode($generator->getBarcode($r->documentor, $generator::TYPE_CODE_128)),
                'entidad' => $r->nomfund ?? 'JEMR'
            ];
        });

        $pdf = Pdf::loadView('pdf.carnet_multiple', ['items' => $items])->setPaper('letter', 'portrait');
        return $pdf->stream("Carnets_Residentes.pdf");
    }

    #[OA\Get(
        path: "/api/formatos/barcodes/productos",
        summary: "Generar listado de códigos de barras de productos",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "PDF con listado de barcodes")]
    )]
    public function listaBarcodesProductos()
    {
        $productos = \DB::table('productos')->where('estado', '1')->orderBy('detalle')->get();
        $generator = new BarcodeGeneratorPNG();
        
        $data = $productos->map(function($p) use ($generator) {
            $code = $p->plu ?? str_pad($p->idproductos, 5, '0', STR_PAD_LEFT);
            return [
                'nombre' => $p->detalle,
                'barcode' => base64_encode($generator->getBarcode($code, $generator::TYPE_CODE_128)),
                'code' => $code
            ];
        });

        $pdf = Pdf::loadView('pdf.lista_barcodes', ['items' => $data, 'titulo' => 'Listado de Productos']);
        return $pdf->stream("Barcodes_Productos.pdf");
    }

    #[OA\Get(
        path: "/api/formatos/barcodes/residentes",
        summary: "Generar listado de códigos de barras de residentes",
        tags: ["Formatos"],
        security: [["bearerAuth" => []]],
        responses: [new OA\Response(response: "200", description: "PDF con listado de barcodes")]
    )]
    public function listaBarcodesResidentes()
    {
        $residentes = Residente::whereIn('estado', ['A', 'E'])->orderBy('nombresr')->get();
        $generator = new BarcodeGeneratorPNG();
        
        $data = $residentes->map(function($r) use ($generator) {
            return [
                'nombre' => "{$r->nombresr} {$r->apellidosr}",
                'barcode' => base64_encode($generator->getBarcode($r->documentor, $generator::TYPE_CODE_128)),
                'code' => $r->documentor
            ];
        });

        $pdf = Pdf::loadView('pdf.lista_barcodes', ['items' => $data, 'titulo' => 'Listado de Residentes']);
        return $pdf->stream("Barcodes_Residentes.pdf");
    }
    public function seguimientoPsicologico($id)
    {
        $seg = \DB::table('seguimientos')->where('idseguimientos', $id)->first();
        if (!$seg) abort(404);

        $res = Residente::findOrFail($seg->idresidentes);
        $pdf = Pdf::loadView('pdf.seguimiento_psicologico', compact('seg', 'res'));
        return $pdf->stream("seguimiento_{$res->documentor}_{$seg->fecha}.pdf");
    }
}
