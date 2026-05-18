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
