@php
    $logoPath = public_path('images/ClassGo1-22.png');
    $logoSrc = (isset($message) && method_exists($message, 'embed') && file_exists($logoPath))
        ? $message->embed($logoPath)
        : rtrim(config('app.url', 'https://classgoapp.com'), '/') . '/images/ClassGo1-22.png';
    $appUrl = rtrim(config('app.url', 'https://classgoapp.com'), '/');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Código para restablecer tu contraseña - ClassGo</title>
</head>
<body style="margin:0;padding:0;background-color:#EDF2F5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#023047;-webkit-font-smoothing:antialiased;">
    <!-- Preheader oculto para vista previa en Gmail/Outlook -->
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">
        Tu código de verificación ClassGo es {{ $code }}. Válido por {{ $expiresInMinutes }} minutos.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#EDF2F5;padding:28px 14px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:580px;background-color:#FFFFFF;border-radius:12px;overflow:hidden;border:1px solid #D9E2E8;border-top:4px solid #219EBC;">

                    <!-- Encabezado corporativo con logo oficial -->
                    <tr>
                        <td style="padding:24px 32px 20px;border-bottom:1px solid #E6EEF2;background-color:#FFFFFF;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        <img src="{{ $logoSrc }}"
                                             alt="ClassGo"
                                             width="168"
                                             style="display:block;border:0;outline:none;text-decoration:none;height:auto;max-width:168px;">
                                    </td>
                                    <td align="right" valign="middle" style="font-size:11px;font-weight:700;letter-spacing:1.1px;text-transform:uppercase;color:#5D7084;">
                                        Seguridad de cuenta
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Cuerpo principal -->
                    <tr>
                        <td style="padding:32px 32px 28px;">
                            <h1 style="margin:0 0 14px;font-size:22px;line-height:1.25;font-weight:800;color:#023047;">
                                Restablece tu contraseña
                            </h1>

                            <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#1E293B;">
                                Hola, <strong style="color:#023047;">{{ $userName }}</strong>:
                            </p>

                            <p style="margin:0 0 24px;font-size:14.5px;line-height:1.65;color:#475569;">
                                Recibimos una solicitud desde la app móvil de <strong>ClassGo</strong> para cambiar la contraseña de tu cuenta
                                @if(!empty($userEmail))
                                    (<span style="color:#023047;font-weight:600;">{{ $userEmail }}</span>)
                                @endif
                                . Usa el siguiente código de verificación dentro de la aplicación:
                            </p>

                            <!-- Bloque del código OTP -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F3F8FB;border:1px solid #CBE4EF;border-radius:10px;margin:0 0 24px;">
                                <tr>
                                    <td align="center" style="padding:22px 20px;">
                                        <div style="font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:#219EBC;margin-bottom:10px;">
                                            Tu código de verificación
                                        </div>
                                        <div style="font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace;font-size:36px;font-weight:800;letter-spacing:10px;color:#023047;line-height:1.2;padding-left:10px;">
                                            {{ $code }}
                                        </div>
                                        <div style="margin-top:10px;font-size:12.5px;color:#52667A;">
                                            Válido por <strong>{{ $expiresInMinutes }} minutos</strong> &middot; De un solo uso
                                        </div>
                                    </td>
                                </tr>
                            </table>

                            <!-- Pasos claros -->
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#FFFBF4;border-left:3px solid #FB8500;border-radius:0 8px 8px 0;margin:0 0 24px;">
                                <tr>
                                    <td style="padding:16px 18px;">
                                        <div style="font-size:13.5px;font-weight:700;color:#023047;margin-bottom:8px;">
                                            Cómo completar el cambio
                                        </div>
                                        <p style="margin:0 0 6px;font-size:13.5px;line-height:1.55;color:#475569;">
                                            <strong style="color:#023047;">1.</strong> Regresa a la app de <strong>ClassGo</strong> (no necesitas abrir ningún enlace web).
                                        </p>
                                        <p style="margin:0 0 6px;font-size:13.5px;line-height:1.55;color:#475569;">
                                            <strong style="color:#023047;">2.</strong> Escribe los 6 dígitos y elige tu nueva contraseña de al menos 8 caracteres.
                                        </p>
                                        <p style="margin:0;font-size:13.5px;line-height:1.55;color:#475569;">
                                            <strong style="color:#023047;">3.</strong> Al confirmar, cerraremos sesiones anteriores en otros dispositivos por seguridad.
                                        </p>
                                    </td>
                                </tr>
                            </table>

                            <!-- Aviso de seguridad -->
                            <p style="margin:0 0 10px;font-size:13.5px;line-height:1.6;color:#475569;">
                                <strong style="color:#023047;">¿No solicitaste este cambio?</strong> Puedes ignorar este mensaje con tranquilidad: tu contraseña actual seguirá intacta y nadie podrá modificar tu cuenta sin este código.
                            </p>
                            <p style="margin:0;font-size:13px;line-height:1.55;color:#64748B;">
                                Nunca compartas este código con terceros. El equipo de ClassGo jamás te lo pedirá por WhatsApp ni por teléfono.
                            </p>
                        </td>
                    </tr>

                    <!-- Pie corporativo -->
                    <tr>
                        <td style="background-color:#F7FAFC;padding:20px 32px;border-top:1px solid #E6EEF2;text-align:center;">
                            <p style="margin:0 0 6px;font-size:12.5px;font-weight:700;color:#023047;">
                                ClassGo &middot; Tutorías académicas en línea
                            </p>
                            <p style="margin:0 0 8px;font-size:12px;color:#64748B;">
                                <a href="{{ $appUrl }}" style="color:#219EBC;text-decoration:none;font-weight:600;">classgoapp.com</a>
                            </p>
                            <p style="margin:0;font-size:11.5px;line-height:1.5;color:#94A3B8;">
                                &copy; {{ date('Y') }} ClassGo. Todos los derechos reservados.<br>
                                Este es un correo automático de seguridad; por favor no respondas a esta dirección.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
