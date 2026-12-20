<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>@yield('title', config('app.name'))</title>
</head>
<body style="margin:0; padding:0; background-color:#f4f5fb; font-family:'Segoe UI',Helvetica,Arial,sans-serif; color:#2b2d2f;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f4f5fb; padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; background-color:#ffffff; border-radius:16px; overflow:hidden; box-shadow:0 2px 8px rgba(43,45,47,0.08);">
          <tr>
            <td align="center" style="background-color:#a2aadb; padding:22px 24px;">
              <span style="font-size:22px; font-weight:700; letter-spacing:0.5px; color:#ffffff;">{{ config('app.name') }}</span>
            </td>
          </tr>
          <tr>
            <td style="padding:32px 32px 8px; font-size:16px; line-height:1.55;">
              @yield('content')
            </td>
          </tr>
          <tr>
            <td style="padding:8px 32px 28px; font-size:14px; line-height:1.5; color:#6b6f73;">
              Saludos,<br>El equipo de {{ config('app.name') }}
            </td>
          </tr>
        </table>
        <p style="font-size:12px; color:#8a8e93; text-align:center; margin:18px 0 0;">
          @yield('footnote', 'Recibiste este correo porque alguien usó esta dirección en ' . config('app.name') . '.')<br>
          © {{ date('Y') }} {{ config('app.name') }}. Todos los derechos reservados.
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
