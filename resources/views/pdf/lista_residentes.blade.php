<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Reporte de Residentes</title>
    <style>
        @page {
            size: letter portrait;
            margin-top: 25mm;
            margin-bottom: 20mm;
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
        h1 {
            font-size: 14pt;
            font-weight: bold;
            color: #941524;
            text-align: center;
            margin: 10px 0 20px 0;
            text-transform: uppercase;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th {
            background-color: #f2f2f2;
            border: 1px solid #ddd;
            padding: 6px;
            font-weight: bold;
            text-align: left;
            font-size: 9pt;
            color: #941524;
        }
        td {
            border: 1px solid #ddd;
            padding: 6px;
            font-size: 8.5pt;
        }
        tr:nth-child(even) {
            background-color: #fafafa;
        }
        .footer-info {
            margin-top: 25px;
            font-size: 9pt;
            font-weight: bold;
            color: #555;
            border-top: 1px solid #ddd;
            padding-top: 10px;
        }
    </style>
</head>
<body>
    <div class="header-logo">
        <img src="{{ public_path($entidad === 'CENTRO JOREC' ? 'images/jorech.png' : 'images/jemr.png') }}">
    </div>
    
    <div class="footer-logo">
        <img src="{{ public_path($entidad === 'CENTRO JOREC' ? 'images/jorech.jpg' : 'images/jemr.jpg') }}">
    </div>

    <h1>{{ $titulo }}</h1>

    <table>
        <thead>
            <tr>
                <th style="width: 5%;">#</th>
                <th style="width: 40%;">Nombre residente</th>
                <th style="width: 13%;">Ingreso</th>
                <th style="width: 14%;">Residente</th>
                <th style="width: 14%;">Acudiente</th>
                <th style="width: 14%;">Código</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td><strong>{{ $item['nombre'] }}</strong></td>
                    <td>{{ $item['ingreso'] }}</td>
                    <td>{{ $item['residente_tel'] }}</td>
                    <td>{{ $item['acudiente_tel'] }}</td>
                    <td>{{ $item['codigo'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($fecha_codigo)
        <div class="footer-info">
            Códigos generados el dia: {{ $fecha_codigo }}
        </div>
    @endif
</body>
</html>
