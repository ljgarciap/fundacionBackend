<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'Helvetica', sans-serif; color: #333; line-height: 1.6; }
        .header { text-align: center; border-bottom: 2px solid #6366f1; padding-bottom: 10px; margin-bottom: 30px; }
        .header h1 { color: #6366f1; margin: 0; text-transform: uppercase; }
        .title { text-align: center; font-weight: bold; font-size: 18px; margin-bottom: 40px; text-decoration: underline; }
        .content { text-align: justify; margin: 0 40px; font-size: 14px; }
        .signatures { margin-top: 100px; display: table; width: 100%; }
        .signature-box { display: table-cell; width: 50%; text-align: center; }
        .line { border-top: 1px solid #000; width: 80%; margin: 0 auto 5px; }
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 10px; color: #999; border-top: 1px solid #eee; padding-top: 5px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $residente->nomfund }}</h1>
        <p>Restaurando Vidas, Construyendo Futuros</p>
    </div>

    <div class="title">CONSENTIMIENTO INFORMADO ADULTO</div>

    <div class="content">
        Yo, <strong>{{ $residente->nombresr }} {{ $residente->apellidosr }}</strong>, 
        identificado con {{ $residente->tipodocumento }} número <strong>{{ $residente->documentor }}</strong> de {{ $residente->expedicionr }}, 
        actuando en calidad de paciente y en total uso de mis facultades mentales, manifiesto mi aceptación voluntaria del acompañamiento psicosocial ofrecido por la Fundación, el cual me ha sido claramente explicado.
        <br><br>
        Entiendo que toda la información concerniente al acompañamiento psicosocial es confidencial, se mantendrá custodiada en los reportes de acompañamiento y no será divulgada ni entregada a ninguna institución externa o individuo sin mi consentimiento expreso, excepto cuando la orden de entrega provenga de una autoridad judicial competente.
        <br><br>
        También entiendo, y por lo tanto estoy de acuerdo con la necesidad de quebrantar este principio de confidencialidad en caso de presentarse situaciones que pongan en grave peligro la integridad física o mental propia o de algún miembro de la comunidad. 
        <br><br>
        En forma expresa manifiesto que he leído y comprendido íntegramente este documento, por lo cual acepto su contenido y las consecuencias que de él se deriven.
    </div>

    <div class="signatures">
        <div class="signature-box">
            <div class="line"></div>
            FIRMA DEL ACUDIENTE<br>
            C.C. {{ $guardian->documento }}
        </div>
        <div class="signature-box">
            <div class="line"></div>
            FIRMA DEL RESIDENTE<br>
            {{ $residente->tipodocumento }} {{ $residente->documentor }}
        </div>
    </div>

    <div class="footer">
        Este documento es parte integral de la historia clínica del residente. Generado electrónicamente el {{ date('d/m/Y') }}.
    </div>
</body>
</html>
