<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Código de verificación</title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Quicksand:wght@300..700&display=swap');
    body, p, h1, h2, h3, a {
      margin: 0; padding: 0; font-family: 'Quicksand', sans-serif;
      font-weight: 400;
    }

  </style>
</head>
<body style="margin:0; padding:0; background-color: #f4f4f7; font-family:Arial, sans-serif;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f4f4f7; padding:10px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px; margin-top:2rem; background-color: #ffffff; border-radius:16px; padding:30px; box-shadow:0 2px 3px rgba(0,0,0,0.16);">
          <tr>
            <td style="padding:30px; text-align:left; color: #2b2d2f;">
                <h1 style="font-size:24px; font-weight:bold; text-align:center; margin:0 0 20px;">Hola, {{ $name }}!!! 🐾</h1>
              <p style="font-size:16px; margin-bottom:20px;">Tu codigo de verificación:</p>
              <p style="text-align:center; margin-bottom:10px;font-size:30px;font-weight:bold;">
                {{ $code }}
              </p>
              <p style="text-align:center;margin-bottom:20px; font-size:10px;color: #6b6f73;">El codigo vencera en 10 minutos</p>
              <p style="font-size:16px;">Saludos,<br>El equipo de JF 🐱</p>
            </td>
          </tr>
        </table>
        <p style="font-size:12px; color: #6b6f73; text-align:center; margin-top:30px; margin-bottom:1rem;">JF © 2025. Todos los derechos reservados.</p>
      </td>
    </tr>
  </table>
</body>
</html>