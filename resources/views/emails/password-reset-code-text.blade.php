ClassGo - Seguridad de cuenta
=============================

Hola, {{ $userName }}:

Recibimos una solicitud desde la app móvil de ClassGo para restablecer la contraseña de tu cuenta{{ !empty($userEmail) ? " ({$userEmail})" : '' }}.

Tu código de verificación (válido por {{ $expiresInMinutes }} minutos):

    {{ $code }}

Cómo completar el cambio:
1. Regresa a la app de ClassGo (no necesitas abrir ningún enlace web).
2. Escribe este código de 6 dígitos y elige tu nueva contraseña (mínimo 8 caracteres).
3. Al confirmar, cerraremos sesiones anteriores en otros dispositivos por seguridad.

¿No solicitaste este cambio?
Puedes ignorar este mensaje con tranquilidad: tu contraseña actual seguirá intacta y nadie podrá modificar tu cuenta sin este código.

--
ClassGo · Tutorías académicas en línea
https://classgoapp.com
