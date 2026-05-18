<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Formulario de Ingreso</title>
    <style>
        /* NATURAL LETTER LAYOUT WITH FIXED MARGINS FOR DOMPDF */
        @page {
            size: letter portrait;
            margin-top: 25mm;    /* Leave space for fixed header (20mm) */
            margin-bottom: 20mm; /* Leave space for fixed footer (14mm) */
            margin-left: 15mm;
            margin-right: 15mm;
        }
        body {
            font-family: 'Helvetica', sans-serif;
            font-size: 8.5pt;
            line-height: 1.25;
            color: #333;
            margin: 0;
            padding: 0;
            background: #fff;
            -webkit-print-color-adjust: exact;
        }
        
        /* HEADERS & FOOTERS POSITIONED FIXED TO REPEAT ON EVERY PAGE AUTOMATICALLY */
        .header-logo {
            position: fixed;
            top: -22mm;
            left: -15mm;
            right: -15mm;
            height: 20mm;
            text-align: center;
        }
        .header-logo img {
            width: 100%;
            height: 20mm;
            object-fit: fill;
        }
        .footer-logo {
            position: fixed;
            bottom: -16mm;
            left: -15mm;
            right: -15mm;
            height: 14mm;
            text-align: center;
        }
        .footer-logo img {
            width: 100%;
            height: 14mm;
            object-fit: fill;
        }

        /* FLEXIBLE PAGE SECTIONS */
        .page-section {
            page-break-after: always;
            position: relative;
            box-sizing: border-box;
            width: 100%;
        }
        .page-section:last-child {
            page-break-after: avoid;
        }

        /* TYPOGRAPHY */
        h1 {
            font-size: 12.5pt;
            font-weight: bold;
            color: #941524;
            text-align: center;
            margin: 0 0 8pt 0;
            text-transform: uppercase;
        }
        h2 {
            font-size: 10pt;
            font-weight: bold;
            color: #941524;
            margin: 10pt 0 5pt 0;
            border-bottom: 1.5px solid #941524;
            padding-bottom: 1.5pt;
            text-transform: uppercase;
        }
        h3 {
            font-size: 9pt;
            font-weight: bold;
            color: #222;
            margin: 8pt 0 4pt 0;
            text-transform: uppercase;
        }
        p {
            margin: 0 0 6pt 0;
            text-align: justify;
            font-size: 8.5pt;
        }
        .text-center {
            text-align: center;
        }

        /* FIELD ROW LAYOUT WITH STANDARD INLINE VALUES TO ENSURE PERFECT BASELINE ALIGNMENT */
        .field-row {
            margin-bottom: 4.5pt;
            clear: both;
            width: 100%;
        }
        .col-50 {
            width: 48%;
            float: left;
        }
        .col-100 {
            width: 100%;
            float: left;
        }
        .col-gap {
            width: 4%;
            float: left;
        }
        .label {
            font-weight: bold;
            color: #111;
        }
        
        /* Changed to display: inline to align perfectly on the same text baseline as the label */
        .value {
            border-bottom: 1px dotted #666;
            color: #444;
            display: inline;
            padding-left: 2px;
            padding-right: 2px;
        }
        
        .clearfix {
            clear: both;
            height: 0;
            font-size: 0;
            line-height: 0;
        }

        /* PREMIUM SIDE-BY-SIDE SIGNATURES & HUELLAS SYSTEM */
        .signatures-section {
            margin-top: 15pt;
            position: relative;
            width: 100%;
        }
        .signature-col {
            width: 45%;
            float: left;
            text-align: left;
            position: relative;
        }
        
        /* Split signature block into 72% left for signature, 25% right for huella */
        .sig-left {
            width: 72%;
            float: left;
            text-align: center;
        }
        .sig-right {
            width: 25%;
            float: right;
            text-align: center;
        }
        
        .huella-box {
            width: 32pt;
            height: 40pt;
            border: 1px dashed #555;
            background: #fbfbfb;
            margin: 0 auto;
            position: relative;
        }
        .huella-box img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        .huella-text {
            font-size: 4.5pt;
            color: #888;
            position: absolute;
            bottom: 2pt;
            left: 0;
            width: 100%;
            text-align: center;
            line-height: 1;
            font-weight: bold;
        }
        .signature-img {
            height: 35pt;
            max-width: 120pt;
            display: block;
            margin: 0 auto;
            object-fit: contain;
        }
        .signature-line {
            border-top: 1px solid #333;
            margin-top: 4pt;
            padding-top: 2pt;
            font-weight: bold;
            font-size: 8pt;
            line-height: 10pt;
            text-align: center;
        }
        
        /* TABLE STYLING */
        table.ident-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8pt;
        }
        table.ident-table td {
            border: 1px solid #444;
            padding: 4pt 6pt;
            font-size: 8pt;
        }
        .block-desc {
            border: 1px solid #444;
            padding: 6pt;
            background: #fafafa;
            margin-bottom: 6pt;
            font-size: 8pt;
            line-height: 1.2;
            text-align: justify;
        }
    </style>
</head>
<body>

@php
    // Extract exact details
    $residenteFirma = null;
    $residenteHuella = null;
    $acudienteFirma = null;
    $acudienteHuella = null;
    $orientadorFirma = null;

    $docu = $acudiente->documento ?? '';
    $expedidou = $acudiente->expedicion ?? '';
    $parentescou = $acudiente->pivot->parentesco ?? 'N/A';
    
    $cedular = $res->documentor ?? '';
    $expedidor = $res->expedicionr ?? '';
    $cedorientador = $historial->cedorientador ?? '';

    // Check Resident assets
    $path1 = base_path('../fundacion/ingreso/firmas/' . $cedular . '.png');
    if (file_exists($path1)) $residenteFirma = $path1;
    $path2 = base_path('../fundacion/ingreso/huellas/' . $cedular . '.png');
    if (file_exists($path2)) $residenteHuella = $path2;

    // Check Acudiente assets
    $path3 = base_path('../fundacion/ingreso/firmas/' . $docu . '.png');
    if (file_exists($path3)) $acudienteFirma = $path3;
    $path4 = base_path('../fundacion/ingreso/huellas/' . $docu . '.png');
    if (file_exists($path4)) $acudienteHuella = $path4;

    // Check Orientador assets
    $path5 = base_path('../fundacion/ingreso/firmas/' . $cedorientador . '.png');
    if (file_exists($path5)) $orientadorFirma = $path5;
@endphp

    <!-- HEADER LOGO (FIXED) -->
    <div class="header-logo">
        <img src="{{ public_path($entidad === 'CENTRO JOREC' ? 'images/jorech.png' : 'images/jemr.png') }}">
    </div>
    
    <!-- FOOTER LOGO (FIXED) -->
    <div class="footer-logo">
        <img src="{{ public_path($entidad === 'CENTRO JOREC' ? 'images/jorech.jpg' : 'images/jemr.jpg') }}">
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 1: FORMULARIO DE INGRESO
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1>Formulario de Ingreso del Residente</h1>
        <p style="margin-bottom: 8pt;">
            Bienvenido a {{ $entidad === 'CENTRO JOREC' ? 'nuestro CENTRO JOREC' : 'nuestra FUNDACIÓN JESÚS ES MI ROCA' }}; por favor llene este formulario de manera precisa, es muy importante para nosotros tener esta información para poder brindar el mejor cuidado posible para usted o para su familiar. Su privacidad es importante para nosotros. La información que comparte con nosotros permanecerá estrictamente confidencial.
        </p>
        
        <h2>Información Personal</h2>
        
        <div class="field-row">
            <div class="col-50">
                <span class="label">Fecha de ingreso:</span>
                <span class="value">{{ $historial->fechaingreso ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Ingresa a:</span>
                <span class="value">{{ $historial->motivoi ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Nombre:</span>
                <span class="value">{{ $res->nombresr }} {{ $res->apellidosr }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Documento:</span>
                <span class="value">{{ $res->tipodocumento ?? 'C.C' }} {{ $res->documentor }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Fecha de nacimiento:</span>
                <span class="value">{{ $res->fechanacimiento }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Seguro social (EPS):</span>
                <span class="value">{{ $res->eps }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Dirección:</span>
                <span class="value">{{ $res->direccionf ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Ciudad:</span>
                <span class="value">{{ $res->ciudad ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Teléfono fijo:</span>
                <span class="value">{{ $res->telefono ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Celular:</span>
                <span class="value">{{ $res->celular ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Estado civil:</span>
                <span class="value">{{ $res->estadocivil ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Nombre del cónyuge:</span>
                <span class="value">{{ $res->conyuge ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Estudios:</span>
                <span class="value">{{ $res->estudios ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Profesión u oficio:</span>
                <span class="value">{{ $res->profesion ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Correo electrónico:</span>
                <span class="value">{{ $res->email ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Acudiente:</span>
                <span class="value">{{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <div class="col-50">
                <span class="label">Nombre del padre:</span>
                <span class="value">{{ $res->padre ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Nombre de la madre:</span>
                <span class="value">{{ $res->madre ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <h2>En caso de emergencia, ¿a quién podemos llamar?</h2>
        
        <div class="field-row">
            <div class="col-50">
                <span class="label">Nombre del acudiente:</span>
                <span class="value">{{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Relación con el paciente:</span>
                <span class="value">{{ $parentescou }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Teléfono de contacto:</span>
                <span class="value">{{ $acudiente->telefono ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Correo de contacto:</span>
                <span class="value">{{ $acudiente->email ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-50">
                <span class="label">Tiempo en la adicción:</span>
                <span class="value">{{ $historial->tiempoadiccion ?? 'N/A' }} {{ $historial->medidatiempo ?? '' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">Drogas usadas:</span>
                <span class="value">{{ $historial->drogasusadas ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <div class="col-50">
                <span class="label">Problemas con la justicia:</span>
                <span class="value">{{ $historial->problemas ?? 'N/A' }}</span>
            </div>
            <div class="col-gap">&nbsp;</div>
            <div class="col-50">
                <span class="label">¿Ha estado preso?:</span>
                <span class="value">{{ $historial->carcel ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-100">
                <span class="label">Fundaciones en las que ha estado:</span>
                <span class="value">{{ $historial->fundaciones ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-100">
                <span class="label">Motivos del retiro:</span>
                <span class="value">{{ $historial->motivos ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>

        <div class="field-row">
            <div class="col-100">
                <span class="label">Cómo se enteró de nosotros:</span>
                <span class="value">{{ $historial->referido ?? 'N/A' }}</span>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 2: ESTADO FÍSICO
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1 class="text-center" style="margin-bottom: 15pt;">Estado Físico</h1>
        
        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Padece alguna enfermedad?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->enfermedades ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">Fecha de su último examen físico:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->fechaexamen ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Cómo calificaría su estado de salud en general?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->estadosalud ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Tiene sus vacunas al día?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->vacunas ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">Diagnóstico por el médico:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->diagnosis ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Toma algún medicamento?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->medicamentos ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Tiene alergias?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->alergias ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 8pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">¿Alguna vez ha estado hospitalizado?:</span>
            <div class="value" style="width: 100%; min-height: 14pt; display: block;">{{ $medico->hospitalizado ?? 'N/A' }}</div>
        </div>

        <div class="field-row" style="margin-bottom: 20pt;">
            <span class="label" style="display: block; margin-bottom: 2pt;">Si ha estado hospitalizado describa:</span>
            <div class="value" style="width: 100%; min-height: 20pt; display: block;">{{ $medico->descripcion ?? 'N/A' }}</div>
        </div>

        <div class="signatures-section">
            <!-- Acudiente Signature and Huella side-by-side -->
            <div class="signature-col">
                <div class="sig-left">
                    @if($acudienteFirma)
                        <img src="{{ $acudienteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA PADRE O ACUDIENTE<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $docu }} de {{ $expedidou }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($acudienteHuella)
                            <img src="{{ $acudienteHuella }}">
                        @else
                            <div class="huella-text">HUELLA<br>ACUDIENTE</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            
            <div style="width: 10%; float: left;">&nbsp;</div>

            <!-- Residente Signature and Huella side-by-side -->
            <div class="signature-col">
                <div class="sig-left">
                    @if($residenteFirma)
                        <img src="{{ $residenteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA DEL RESIDENTE<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $cedular }} de {{ $expedidor }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($residenteHuella)
                            <img src="{{ $residenteHuella }}">
                        @else
                            <div class="huella-text">HUELLA<br>RESIDENTE</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 3: AUTORIZACIÓN IMÁGENES Y VIDEOS
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1 class="text-center" style="font-size: 11pt; line-height: 1.25; margin-bottom: 4pt;">
            Autorización para la publicación de<br>Imágenes y Videos de los Residentes
        </h1>
        <h3 class="text-center" style="font-size: 9.5pt; margin-top: 0; margin-bottom: 12pt; color: #941524;">
            {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}
        </h3>
        
        <p>
            Con la inclusión de las nuevas tecnologías dentro de los medios didácticos al alcance de la comunidad y la posibilidad de que en estos puedan aparecer imágenes y/o videos de sus hijos, durante la realización de actividades organizadas por la Fundación, y dado que el derecho a la propia imagen está reconocido en la Constitución y la regulación por la ley sobre el derecho al honor, a la identidad personal, familiar y a la propia.
        </p>
        <p>
            La Junta Directiva de la {{ $entidad === 'CENTRO JOREC' ? 'institución CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }} pide a los padres y/o acudientes legales para poder publicar (o negar su publicación), las imágenes en las cuales aparezcan individualmente o en grupo en el desarrollo de su tratamiento y que se puedan realizar a los jóvenes por parte de la Fundación en las diferentes actividades realizadas en la Institución y fuera de la misma.
        </p>
        
        <div style="border-top: 1px dashed #333; margin: 12pt 0;"></div>
        
        <p>
            Yo, <span class="label">{{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}</span> con CC: <span class="label">{{ $docu }}</span> de <span class="label">{{ $expedidou }}</span> Padre o Acudiente del Residente <span class="label">{{ $res->nombresr }} {{ $res->apellidosr }}</span> del {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}.
        </p>
        <p>
            <span class="label">{{ $acudiente->autorizacion ?? 'SI' }}</span> doy mi consentimiento para que mi hijo aparezca en las fotografías y/o videos que se publiquen en la página Web, y redes sociales como: Facebook, whatsapp e Instagram de la institución de forma individual o de grupo, durante la realización de actividades.
        </p>
        <p style="margin-top: 12pt; margin-bottom: 15pt;">
            <strong>Lugar y fecha:</strong> Mesa de los santos, {{ $historial->fechaingreso ?? 'N/A' }}.
        </p>

        <div class="signatures-section">
            <div class="signature-col">
                <div class="sig-left">
                    @if($acudienteFirma)
                        <img src="{{ $acudienteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA DE QUIEN AUTORIZA<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $docu }} de {{ $expedidou }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($acudienteHuella)
                            <img src="{{ $acudienteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            
            <div style="width: 10%; float: left;">&nbsp;</div>

            <div class="signature-col">
                <div class="sig-left">
                    @if($residenteFirma)
                        <img src="{{ $residenteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA DEL RESIDENTE<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $cedular }} de {{ $expedidor }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($residenteHuella)
                            <img src="{{ $residenteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 4: MANEJO DE DATOS ACUDIENTE
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1 style="margin-bottom: 12pt;">Autorización para el manejo de datos personales (Acudiente)</h1>
        
        <p style="line-height: 1.4; margin-bottom: 8pt;">
            Yo <span class="label">{{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}</span>, identificado(a) con la cédula de ciudadanía No. <span class="label">{{ $docu }}</span> expedida en <span class="label">{{ $expedidou }}</span>, manifiesto por medio de este documento que he recibido de la {{ $entidad === 'CENTRO JOREC' ? 'institución CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }} la información acerca del uso de mis datos personales, los cuales serán utilizados dentro del objeto social de la institución para los fines pertinentes por los cuales fue tomada la correspondiente información, así mismo manifiesto que me fue informado que mis datos personales serán usados por la institución, única y exclusivamente para mantenerme informado(a) sobre actividades institucionales, realizar promoción de servicios y eventos de la Institución, para el cumplimiento de obligaciones contractuales; por consiguiente manifiesto que otorgo autorización PREVIA, EXPLICITA, INEQUÍVOCA e INFORMADA a la {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}, para el uso de mis datos personales, para los fines descritos anteriormente los cuales a partir del momento de la firma de la presente autorización, hará parte de la base de datos de la institución que tiene de sus residentes y demás personas relacionadas con la Institución.
        </p>
        <p style="line-height: 1.4; margin-bottom: 8pt;">
            Así mismo, declaro que me fueron informados los derechos que como titular de la información puedo ejercer, tales como:
        </p>
        <ol style="line-height: 1.4; font-size: 8.5pt; margin-bottom: 12pt; padding-left: 15pt;">
            <li>Conocer, actualizar y rectificar mis datos personales.</li>
            <li>Recibir información acerca del uso que la institución le da a mis datos personales.</li>
            <li>Solicitar una relación detallada acerca de mis datos personales registrados en la base de datos de la Institución.</li>
            <li>Autorizar a la institución a suministrar mis datos personales únicamente a aquellas personas o empresas que la Ley o el suscrito determinen.</li>
        </ol>
        
        <p style="margin-top: 10pt; margin-bottom: 25pt;">
            La presente autorización se suscribe en Piedecuesta, a {{ $historial->fechaingreso ?? 'N/A' }}.
        </p>

        <div class="signatures-section">
            <div class="signature-col" style="float: none; margin: 0 auto; width: 50%;">
                <div class="sig-left">
                    @if($acudienteFirma)
                        <img src="{{ $acudienteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        {{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $docu }} de {{ $expedidou }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($acudienteHuella)
                            <img src="{{ $acudienteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 5: MANEJO DE DATOS RESIDENTE
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1 style="margin-bottom: 12pt;">Autorización para el manejo de datos personales (Residente)</h1>
        
        <p style="line-height: 1.4; margin-bottom: 8pt;">
            Yo <span class="label">{{ $res->nombresr }} {{ $res->apellidosr }}</span>, identificado(a) con <span class="label">{{ $res->tipodocumento ?? 'C.C.' }}</span> No. <span class="label">{{ $cedular }}</span> expedida en <span class="label">{{ $expedidor }}</span>, manifiesto por medio de este documento que he recibido de la {{ $entidad === 'CENTRO JOREC' ? 'institución CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }} la información acerca del uso de mis datos personales, los cuales serán utilizados dentro del objeto social de la institución para los fines pertinentes por los cuales fue tomada la correspondiente información, así mismo manifiesto que me fue informado que mis datos personales serán usados por la institución, única y exclusivamente para mantenerme informado(a) sobre actividades institucionales, realizar promoción de servicios y eventos de la Institución, para el cumplimiento de obligaciones contractuales; por consiguiente manifiesto que otorgo autorización PREVIA, EXPLICITA, INEQUÍVOCA e INFORMADA a la {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}, para el uso de mis datos personales, para los fines descritos anteriormente los cuales a partir del momento de la firma de la presente autorización, hará parte de la base de datos de la institución que tiene de sus residentes y demás personas relacionadas con la Institución.
        </p>
        <p style="line-height: 1.4; margin-bottom: 8pt;">
            Así mismo, declaro que me fueron informados los derechos que como titular de la información puedo ejercer, tales como:
        </p>
        <ol style="line-height: 1.4; font-size: 8.5pt; margin-bottom: 12pt; padding-left: 15pt;">
            <li>Conocer, actualizar y rectificar mis datos personales.</li>
            <li>Recibir información acerca del uso que la institución le da a mis datos personales.</li>
            <li>Solicitar una relación detallada acerca de mis datos personales registrados en la base de datos de la Institución.</li>
            <li>Autorizar a la institución a suministrar mis datos personales únicamente a aquellas personas o empresas que la Ley o el suscrito determinen.</li>
        </ol>
        
        <p style="margin-top: 10pt; margin-bottom: 25pt;">
            La presente autorización se suscribe en Piedecuesta, a {{ $historial->fechaingreso ?? 'N/A' }}.
        </p>

        <div class="signatures-section">
            <div class="signature-col" style="float: none; margin: 0 auto; width: 50%;">
                <div class="sig-left">
                    @if($residenteFirma)
                        <img src="{{ $residenteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        {{ $res->nombresr }} {{ $res->apellidosr }}<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $cedular }} de {{ $expedidor }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($residenteHuella)
                            <img src="{{ $residenteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 6: DECLARACIÓN DE INDEMNIDAD
         ───────────────────────────────────────────────────────── -->
    <div class="page-section">
        <h1 class="text-center" style="margin-bottom: 8pt;">Declaración de Indemnidad</h1>
        
        <table class="ident-table">
            <tr>
                <td colspan="2"><span class="label">Nombre del residente:</span> {{ $res->nombresr }} {{ $res->apellidosr }}</td>
            </tr>
            <tr>
                <td><span class="label">Identificación:</span> {{ $res->tipodocumento ?? 'C.C' }} {{ $cedular }}</td>
                <td><span class="label">Lugar de Expedición:</span> {{ $expedidor }}</td>
            </tr>
        </table>

        <h3 style="margin-top: 6pt; margin-bottom: 2pt;">1. Declaración de la {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }}</h3>
        <div class="block-desc" style="margin-bottom: 6pt; padding: 4pt;">
            a. No se hace responsable de ningún tipo de perjuicio material, ni daño alguno que ocasione la persona o cosa dentro y/o fuera de la institución.<br>
            b. No tendrá ninguna responsabilidad penal, civil, administrativa, laboral de ninguna naturaleza.
        </div>

        <h3 style="margin-top: 6pt; margin-bottom: 2pt;">2. Declaración del Residente</h3>
        <div class="block-desc" style="font-size: 7.8pt; line-height: 1.2; margin-bottom: 12pt; padding: 4pt;">
            a. Declaro en el presente documento que exonero a la {{ $entidad === 'CENTRO JOREC' ? 'CENTRO JOVENES RESTAURADOS EN CRISTO' : 'FUNDACIÓN JESÚS ES MI ROCA' }} de responsabilidades penales o civiles.<br>
            b. Que la Institución no se hará responsable de cualquier posible accidente que ocasione en mí un daño permanente o transitorio, ni el deterioro de mi salud por causas naturales.<br>
            c. Que la institución no se hará responsable de mis fugas y de lo que posiblemente pueda ocasionarme dicha fuga.<br>
            d. Que la institución no se hará responsable de un posible suicidio dentro o fuera de la institución.<br>
            e. La institución no responderá por jóvenes que por su cuadro clínico presente síntomas de depresión o sufran de esta enfermedad y atenten contra su vida.<br>
            f. La institución no responderá por objetos de valor de jóvenes que se ausenten de la fundación; las prendas dejadas tales como ropa, útiles de aseo y demás pertenencias, la familia tendrá un plazo máximo de ocho días para buscar dichas pertenencias, si no lo hace en este lapso de tiempo la fundación no se hará responsable de las mismas.<br>
            g. La colchoneta que ingresa a la fundación quedará donada a la institución.<br>
            h. Acudiente que tome la decisión de retirar al residente del tratamiento, o si este se fuga, la Fundación no hará devolución de dineros pagados a la institución.
        </div>

        <div class="signatures-section">
            <div class="signature-col">
                <div class="sig-left">
                    @if($acudienteFirma)
                        <img src="{{ $acudienteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA DEL ACUDIENTE<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $docu }} de {{ $expedidou }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($acudienteHuella)
                            <img src="{{ $acudienteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            
            <div style="width: 10%; float: left;">&nbsp;</div>

            <div class="signature-col">
                <div class="sig-left">
                    @if($residenteFirma)
                        <img src="{{ $residenteFirma }}" class="signature-img">
                    @else
                        <div style="height: 35pt;"></div>
                    @endif
                    <div class="signature-line">
                        FIRMA DEL RESIDENTE<br>
                        <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $cedular }} de {{ $expedidor }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box">
                        @if($residenteHuella)
                            <img src="{{ $residenteHuella }}">
                        @else
                            <div class="huella-text">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

    <!-- ─────────────────────────────────────────────────────────
         PÁGINA 7: DECLARACIÓN FAMILIAR Y CONSENTIMIENTO
         ───────────────────────────────────────────────────────── -->
    <div class="page-section" style="font-size: 8pt; line-height: 1.2;">
        <h3 style="margin-top: 0; margin-bottom: 2pt;">3. Declaración Familiar</h3>
        <div class="block-desc" style="font-size: 7.8pt; margin-bottom: 4pt; padding: 4pt;">
            a. Declaro que he entendido y acatado lo anterior expuesto, sin embargo, doy pleno consentimiento.<br>
            b. Acudiente o familiar: {{ $acudiente->nombres ?? 'N/A' }} {{ $acudiente->apellidos ?? '' }}
        </div>
        
        <!-- Declaración Familiar Signature with Document ID perfectly inline underneath -->
        <div style="margin-bottom: 6pt; position: relative; width: 100%;">
            <div style="float: left; width: 50%;">
                @if($acudienteFirma)
                    <img src="{{ $acudienteFirma }}" style="height: 45pt; object-fit: contain; display: block;">
                @else
                    <div style="height: 45pt;"></div>
                @endif
                <div style="border-top: 1px solid #333; font-size: 7pt; font-weight: bold; margin-top: 1pt;">
                    FIRMA ACUDIENTE (PARENTESCO: {{ $parentescou }})<br>
                    <span style="font-weight: normal; font-size: 7.5pt;">C.C. {{ $docu }} de {{ $expedidou }}</span>
                </div>
            </div>
            <div class="clearfix"></div>
        </div>

        <h2 class="text-center" style="margin: 4pt 0; font-size: 9.5pt; border: none; padding: 0;">Consentimiento Informado</h2>
        
        <h3 style="margin: 2pt 0 1pt 0;">4. Datos de Identificación</h3>
        <table class="ident-table" style="margin-bottom: 4pt; font-size: 7.8pt;">
            <tr>
                <td style="padding: 2.5pt 4pt;"><span class="label">Nombre del residente:</span> {{ $res->nombresr }} {{ $res->apellidosr }}</td>
            </tr>
            <tr>
                <td style="padding: 2.5pt 4pt;"><span class="label">Identificación:</span> {{ $res->tipodocumento ?? 'C.C' }} {{ $cedular }} &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; <span class="label">Lugar de Expedición:</span> {{ $expedidor }}</td>
            </tr>
            <tr>
                <td style="font-size: 7.5pt; line-height: 1.15; padding: 2.5pt 4pt;">
                    <span class="label">Nombre Técnico del tratamiento:</span> Proceso de Rehabilitación a través de Tratamiento psicoterapéutico y talleres de formación espiritual para prevenir el consumo y ayuda profesional para reinsertarse de nuevo a la sociedad.
                </td>
            </tr>
        </table>

        <h3 style="margin: 2pt 0 1pt 0;">5. Declaración del Usuario</h3>
        <div class="block-desc" style="font-size: 7.5pt; margin-bottom: 4pt; padding: 3pt; line-height: 1.15;">
            a. Me han explicado y he comprendido satisfactoriamente la naturaleza y el propósito del tratamiento ofrecido por la institución incluyendo las restricciones establecidas durante el proceso, reglamento interno, riesgos y beneficios, así como alternativas de otros tratamientos. Soy consciente de que no existen garantías absolutas del resultado del tratamiento ya que depende de mí, con la fuerza de voluntad y empeño que coloque en el tratamiento. Con la posibilidad de poderlo revocar en cualquier momento.<br>
            b. Doy mi consentimiento para que se implemente el tratamiento descrito anteriormente y los procedimientos complementarios que sean necesarios y/o convenientes durante la ejecución del mismo a juicio de las personas que lo llevan a cabo.<br>
            c. En cualquier caso deseo que se me respeten mis derechos humanos y mis derechos como usuario, convicciones y la confidencialidad de la información que proporcione.
        </div>

        <h3 style="margin: 2pt 0 1pt 0;">6. Declaraciones y Firmas</h3>
        <div style="font-size: 7.5pt; line-height: 1.15; margin-bottom: 3pt;">
            a. <span class="label">Orientador responsable:</span> {{ $historial->orientador ?? 'N/A' }} (C.C. {{ $historial->cedorientador ?? 'N/A' }})<br>
            He informado al usuario del propósito y naturaleza del tratamiento descrito anteriormente, de otras alternativas, posibles riesgos y beneficios, así como los resultados que se esperan.
        </div>
        
        <!-- Orientador Signature left-aligned -->
        <div style="margin: 12pt 0 6pt 0; position: relative; width: 100%;">
            <div style="float: left; width: 50%;">
                @if($orientadorFirma)
                    <img src="{{ $orientadorFirma }}" style="height: 36pt; object-fit: contain; display: block;">
                @else
                    <div style="height: 36pt;"></div>
                @endif
                <div style="border-top: 1px solid #333; font-size: 7.5pt; font-weight: bold; margin-top: 2pt;">
                    FIRMA DEL ORIENTADOR (C.C. {{ $cedorientador }})
                </div>
            </div>
            <div class="clearfix"></div>
        </div>

        <div style="font-size: 7.5pt; line-height: 1.15; margin-bottom: 5pt;">
            b. <span class="label">Tutor legal o familiar:</span> Sé que el usuario en mención; ha sido considerado incapaz de tomar por sí mismo la decisión de aceptar o rechazar el tratamiento descrito anteriormente. El orientador me ha explicado de forma satisfactoria que es, cómo se hace y para qué sirve el tratamiento. También me ha explicado sus riesgos y beneficios. He comprendido lo anterior perfectamente y por ello doy mi consentimiento para que el equipo de profesionales implemente el tratamiento bajo la asesoría del cuerpo administrativo del centro.<br>
            c. Así mismo la afiliación a salud, gastos médicos, traslado a centros asistenciales, medicamentos y demás tratamientos en cuestión de salud, los gastos de los mismos correrán por cuenta del tutor legal o familiar.<br>
            d. Dicha documentación debe ser autenticada ante la respectiva notaría local para su legalidad.
        </div>

        <!-- Bottom double signatures - Perfectly side-by-side with footprints on the right -->
        <div class="signatures-section" style="margin-top: 25pt;">
            <div class="signature-col">
                <div class="sig-left">
                    @if($acudienteFirma)
                        <img src="{{ $acudienteFirma }}" style="height: 38pt; max-width: 90pt; display: block; margin: 0 auto; object-fit: contain;">
                    @else
                        <div style="height: 38pt;"></div>
                    @endif
                    <div class="signature-line" style="font-size: 7.5pt; margin-top: 2pt; padding-top: 2pt;">
                        FIRMA TUTOR LEGAL / FIADOR<br>
                        <span style="font-weight: normal; font-size: 6.5pt;">C.C. {{ $docu }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box" style="width: 32pt; height: 42pt;">
                        @if($acudienteHuella)
                            <img src="{{ $acudienteHuella }}" style="width: 100%; height: 100%; object-fit: contain;">
                        @else
                            <div class="huella-text" style="font-size: 5pt; bottom: 3pt;">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            
            <div style="width: 10%; float: left;">&nbsp;</div>

            <div class="signature-col">
                <div class="sig-left">
                    @if($residenteFirma)
                        <img src="{{ $residenteFirma }}" style="height: 38pt; max-width: 90pt; display: block; margin: 0 auto; object-fit: contain;">
                    @else
                        <div style="height: 38pt;"></div>
                    @endif
                    <div class="signature-line" style="font-size: 7.5pt; margin-top: 2pt; padding-top: 2pt;">
                        FIRMA DEL RESIDENTE<br>
                        <span style="font-weight: normal; font-size: 6.5pt;">C.C. {{ $cedular }}</span>
                    </div>
                </div>
                <div class="sig-right">
                    <div class="huella-box" style="width: 32pt; height: 42pt;">
                        @if($residenteHuella)
                            <img src="{{ $residenteHuella }}" style="width: 100%; height: 100%; object-fit: contain;">
                        @else
                            <div class="huella-text" style="font-size: 5pt; bottom: 3pt;">HUELLA</div>
                        @endif
                    </div>
                </div>
                <div class="clearfix"></div>
            </div>
            <div class="clearfix"></div>
        </div>
    </div>

</body>
</html>
