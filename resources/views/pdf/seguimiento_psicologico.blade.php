<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'Helvetica', sans-serif; font-size: 12px; color: #333; margin: 0; padding: 0; }
        .header { text-align: center; margin-bottom: 20px; }
        .header img { width: 100%; }
        .footer { position: fixed; bottom: -20px; left: 0; right: 0; text-align: center; }
        .footer img { width: 100%; }
        .content { padding: 40px; }
        h1 { font-size: 18px; text-align: center; color: #000; margin-bottom: 30px; border-bottom: 2px solid #333; padding-bottom: 10px; }
        .section-title { font-weight: bold; background: #f0f0f0; padding: 5px 10px; margin-top: 20px; border-radius: 4px; }
        .data-row { margin-top: 10px; display: flex; }
        .label { font-weight: bold; min-width: 100px; }
        .text-block { margin-top: 10px; line-height: 1.6; text-align: justify; }
        .divider { border-bottom: 1px dashed #ccc; margin: 20px 0; }
        .signature-area { margin-top: 60px; display: table; width: 100%; }
        .signature-box { display: table-cell; width: 50%; text-align: center; }
        .sig-line { border-top: 1px solid #000; width: 80%; margin: 40px auto 5px; }
    </style>
</head>
<body>
    <div class="header">
        <img src="{{ public_path($res->nomfund === 'CENTRO JOREC' ? 'images/jorech.png' : 'images/jemr.png') }}">
    </div>

    <div class="content">
        <h1>REGISTRO DE ATENCIÓN INDIVIDUAL</h1>

        <div class="section-title">Información General</div>
        <div style="margin-top: 10px;">
            <table width="100%">
                <tr>
                    <td width="50%"><strong>Fecha:</strong> {{ $seg->fecha }}</td>
                    <td width="50%"><strong>Hora:</strong> {{ $seg->hora }}</td>
                </tr>
                <tr>
                    <td><strong>Residente:</strong> {{ $res->nombresr }} {{ $res->apellidosr }}</td>
                    <td><strong>Documento:</strong> {{ $res->tipodocumento }} {{ $res->documentor }}</td>
                </tr>
            </table>
        </div>

        <div class="divider"></div>

        <div class="section-title">Descripción breve de la Atención Individual Realizada</div>
        <div class="text-block">{{ $seg->resumen }}</div>

        <div class="divider"></div>

        <div class="section-title">Descripción de la Actitud, Estado de Ánimo y Lenguaje</div>
        <div class="text-block">{{ $seg->evaluacion }}</div>

        <div class="divider"></div>

        <div class="section-title">Técnicas Psicológicas o Estrategias Psicoeducativas Abordadas</div>
        <div class="text-block">{{ $seg->tecnicas }}</div>

        <div class="divider"></div>

        <div class="section-title">Tarea a realizar por el paciente</div>
        <div class="text-block">{{ $seg->tarea }}</div>

        <div class="signature-area">
            <div class="signature-box">
                <div class="sig-line"></div>
                Firma del Profesional<br>
                {{ auth()->user()->nombres }} {{ auth()->user()->apellidos }}
            </div>
            <div class="signature-box">
                <div class="sig-line"></div>
                Firma del Residente<br>
                C.C. {{ $res->documentor }}
            </div>
        </div>
    </div>

    <div class="footer">
        <img src="{{ public_path($res->nomfund === 'CENTRO JOREC' ? 'images/jorecl.png' : 'images/jemr.jpg') }}">
    </div>
</body>
</html>
