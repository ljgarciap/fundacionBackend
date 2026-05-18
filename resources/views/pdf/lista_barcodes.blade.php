<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: 'Helvetica', sans-serif; }
        .barcode-item { display: inline-block; width: 45%; margin: 10px; padding: 10px; border: 1px solid #eee; text-align: center; }
        .barcode-item img { width: 100%; height: 15mm; }
        .nombre { font-size: 10pt; font-weight: bold; margin-bottom: 5px; }
        .codigo { font-size: 8pt; color: #666; }
        h1 { text-align: center; font-size: 18pt; border-bottom: 2px solid #333; padding-bottom: 10px; }
    </style>
</head>
<body>
    <h1>{{ $titulo }}</h1>
    <div class="container">
        @foreach($items as $item)
            <div class="barcode-item">
                <div class="nombre">{{ $item['nombre'] }}</div>
                <img src="data:image/png;base64,{{ $item['barcode'] }}">
                <div class="codigo">{{ $item['code'] }}</div>
            </div>
        @endforeach
    </div>
</body>
</html>
