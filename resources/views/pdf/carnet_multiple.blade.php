<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Carnets de Residentes</title>
    <style>
        @page {
            size: letter portrait;
            margin: 15mm;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Helvetica', sans-serif;
            background: #fff;
            color: #333;
            -webkit-print-color-adjust: exact;
        }
        .print-container {
            width: 100%;
            text-align: center;
            margin-top: 10pt;
        }
        .print-header {
            margin-bottom: 25pt;
            border-bottom: 1px solid #ddd;
            padding-bottom: 10pt;
        }
        .print-header h2 {
            margin: 0 0 5pt 0;
            font-size: 16pt;
            color: #941524;
            text-transform: uppercase;
        }
        .print-header p {
            margin: 0;
            font-size: 9.5pt;
            color: #666;
            line-height: 1.4;
        }
        
        .cards-wrapper {
            margin: 0 auto;
            width: 490pt;
        }
        
        /* CARD OUTLINE WITH DASHED CUTTING GUIDELINES */
        .card-outline {
            width: 241pt;
            height: 153pt;
            border: 1px dashed #777;
            margin-bottom: 0;
            background: #fff;
            position: relative;
            overflow: hidden;
            box-sizing: border-box;
            text-align: left;
        }
        
        /* NO PADDING directly on card-side to avoid box-sizing expansion in DomPDF */
        .card-side {
            width: 100%;
            height: 100%;
            position: relative;
            box-sizing: border-box;
            padding: 0;
            margin: 0;
        }
        
        /* FRONT SIDE STYLES */
        .front-container {
            padding-top: 8pt;
        }
        
        .footer-bar {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 14pt;
            background: #941524;
            color: #fff;
            text-align: center;
            font-size: 5.5pt;
            font-weight: bold;
            line-height: 14pt;
            text-transform: uppercase;
        }

        /* BACK SIDE STYLES */
        .back-container {
            background: #fafafa;
        }
        .back-title {
            font-size: 8pt;
            font-weight: bold;
            color: #941524;
            text-align: center;
            margin-bottom: 4pt;
            text-transform: uppercase;
            border-bottom: 1px solid #ddd;
            padding-bottom: 2pt;
        }
        .back-info {
            font-size: 7.5pt;
            line-height: 11pt;
            color: #333;
        }
        .back-info p {
            margin: 2pt 0;
        }
        .back-info strong {
            color: #111;
        }
    </style>
</head>
<body>
    <div class="print-container">
        <div class="print-header">
            <h2>Carnets de Residentes Oficiales</h2>
            <p><strong>Instrucciones:</strong> Imprima este documento en cartulina o papel opalina de alta calidad, recorte por la línea punteada exterior y doble a la mitad por la línea discontinua central para laminar.</p>
        </div>
        
        @foreach($items as $item)
            @php
                $res = $item['res'];
                $acudiente = $item['acudiente'];
                $barcode = $item['barcode'];
                $entidad = $item['entidad'];
            @endphp
            <div class="cards-wrapper" style="margin-top: 15pt; margin-bottom: 15pt;">
                <table style="width: 100%; border-collapse: collapse; border: none; table-layout: fixed; margin: 0 auto;">
                    <tr>
                        <td style="width: 241pt; padding: 0; vertical-align: top; border-right: 1px dashed #777;">
                            <!-- FRONT SIDE -->
                            <div class="card-outline" style="border-right: none;">
                                <div class="card-side front-container">
                                    <div style="margin-left: 8pt; margin-right: 8pt; height: 22pt; text-align: center; margin-bottom: 4pt;">
                                        @if($entidad === 'CENTRO JOREC')
                                            <img src="{{ public_path('images/jorech.png') }}" style="height: 20pt; max-width: 223pt; object-fit: contain;">
                                        @else
                                            <img src="{{ public_path('images/jemr.png') }}" style="height: 20pt; max-width: 223pt; object-fit: contain;">
                                        @endif
                                    </div>
                                    
                                    <!-- Fixed width 223pt table with 8pt left/right margins to guarantee pixel-perfect centering without layout overflow -->
                                    <table style="width: 223pt; margin-left: 8pt; margin-right: 8pt; border-collapse: collapse; border: none; table-layout: fixed; margin-top: 2pt;">
                                        <tr>
                                            <td style="width: 155pt; vertical-align: top; padding-right: 6pt; text-align: left;">
                                                <div>
                                                    <h3 style="margin: 0 0 3pt 0; font-size: 8.5pt; color: #941524; text-transform: uppercase; font-weight: bold; line-height: 10pt;">
                                                        {{ $res->nombresr }}<br>{{ $res->apellidosr }}
                                                    </h3>
                                                    <p style="margin: 2pt 0; font-size: 7.5pt; color: #333; line-height: 9pt;">
                                                        <strong>C.C:</strong> {{ $res->documentor }}
                                                    </p>
                                                    <p style="margin: 2pt 0; font-size: 7.5pt; color: #333; line-height: 9pt;">
                                                        <strong>EPS:</strong> {{ $res->eps }}
                                                    </p>
                                                </div>
                                            </td>
                                            <td style="width: 68pt; vertical-align: top; padding: 0; text-align: right;">
                                                <div style="width: 58pt; height: 68pt; border: 1px solid #ccc; background: #f5f5f5; text-align: center; font-size: 7.5pt; color: #888; line-height: 68pt; font-weight: bold; text-transform: uppercase; display: inline-block;">
                                                    Foto
                                                </div>
                                            </td>
                                        </tr>
                                    </table>
                                    
                                    <!-- Centered Barcode within the 223pt bounded width -->
                                    <div style="text-align: center; margin-top: 10pt; height: 26pt; width: 223pt; margin-left: 8pt;">
                                        <img src="data:image/png;base64,{{ $barcode }}" style="width: 120pt; height: 15pt;">
                                        <p style="margin: 1pt 0 0 0; font-size: 5.5pt; letter-spacing: 1.5pt; font-weight: bold; color: #000;">{{ $res->documentor }}</p>
                                    </div>
                                    
                                    <div class="footer-bar">
                                        {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td style="width: 241pt; padding: 0; vertical-align: top;">
                            <!-- BACK SIDE -->
                            <div class="card-outline" style="border-left: none;">
                                <div class="card-side back-container">
                                    <!-- Padding wrapped inside a child container to prevent parent box size expansion in DomPDF -->
                                    <div style="padding: 10pt; height: 100%; box-sizing: border-box;">
                                        <div class="back-title">Información de Seguridad</div>
                                        
                                        <div class="back-info" style="margin-top: 6pt;">
                                            <p><strong>Fecha Nacimiento:</strong> {{ $res->fechanacimiento }}</p>
                                            <p><strong>Fecha Ingreso:</strong> {{ $res->historial->fechaingreso ?? 'N/A' }}</p>
                                            <p><strong>Acudiente:</strong> {{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}</p>
                                        </div>
                                        
                                        <div style="border-top: 1px dashed #ccc; margin: 8pt 0;"></div>
                                        
                                        <!-- Relative flow to guarantee visibility -->
                                        <div style="font-size: 5.5pt; line-height: 8pt; color: #666; text-align: center; font-style: italic; margin-top: 8pt;">
                                            Finca los pinos 1.5 kms después del peaje La Punta via Mesa de los Santos<br>
                                            Tels: 318 360 49 13 / 316 460 76 43
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>
            
            @if(($loop->iteration % 3) == 0 && !$loop->last)
                <div style="page-break-after: always; height: 1px; clear: both;"></div>
            @endif
        @endforeach
    </div>
</body>
</html>
