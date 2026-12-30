<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterUserRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\RegisterService;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
class AuthController extends Controller
{
    use ApiResponser;

     /**
     * Register api
     *
     * @return \Illuminate\Http\Response
     */

     public function register(RegisterUserRequest $request)
     {

        $response = isDemoSite();
        if( $response ){
            return $this->error(data: null,message: __('general.demosite_res_txt'),code: Response::HTTP_FORBIDDEN);
        }

         $registerService                = new RegisterService();
         $user                           = $registerService->registerUser($request);
         $success['token']               = $user->token;
         $success['user']                = new UserResource($user);
         $success['email_verfied']       = $user->email_verified_at;
         return $this->success($success, __('api.user_register_successfully'));
     }

    /**
     * Login api
     *
     * @return \Illuminate\Http\Response
     */

    public function login(LoginRequest $request){
        \Log::info('Entró a login', $request->all());
        if(Auth::attempt(['email' => $request->email, 'password' => $request->password])){

            $user = Auth::user();
            
            try {
                $user->load([
                    'profile:id,user_id,first_name,last_name,gender,recommend_tutor,intro_video,native_language,verified_at,slug,image,tagline,description,phone_number,price,created_at,updated_at',
                    'address:country_id,state_id,city,address',
                    'roles',
                    'userWallet:id,user_id,amount'
                ]);
                
                // Verificar que roles sea una colección válida
                if (!($user->roles instanceof \Illuminate\Database\Eloquent\Collection)) {
                    $user->setRelation('roles', collect($user->roles ? [$user->roles] : []));
                }
                
                // Verificar que address sea un modelo individual, no una colección
                if ($user->address && !($user->address instanceof \App\Models\Address)) {
                    \Log::warning('Address no es un modelo individual para usuario: ' . $user->id);
                    $user->setRelation('address', null);
                }
                
                // Verificar si hay múltiples addresses para este usuario
                $addressCount = \DB::table('addresses')
                    ->where('addressable_id', $user->id)
                    ->where('addressable_type', 'App\\Models\\User')
                    ->count();
                
                if ($addressCount > 1) {
                    \Log::warning('Usuario ' . $user->id . ' tiene ' . $addressCount . ' addresses. Usando el más reciente.');
                    // Forzar que use solo el address más reciente
                    $latestAddress = \DB::table('addresses')
                        ->where('addressable_id', $user->id)
                        ->where('addressable_type', 'App\\Models\\User')
                        ->orderBy('created_at', 'desc')
                        ->first();
                    
                    if ($latestAddress) {
                        $addressModel = new \App\Models\Address();
                        $addressModel->fill((array) $latestAddress);
                        $user->setRelation('address', $addressModel);
                    } else {
                        $user->setRelation('address', null);
                    }
                }
                
                // Asegurar que el campo available_for_tutoring esté disponible
                $user->available_for_tutoring = $user->available_for_tutoring ?? true;
                
                \Log::info('Relaciones cargadas exitosamente para usuario: ' . $user->id);
                
            } catch (\Exception $e) {
                \Log::error('Error cargando relaciones para usuario ' . $user->id . ': ' . $e->getMessage());
                \Log::error('Stack trace: ' . $e->getTraceAsString());
                
                // Intentar cargar sin address si hay problema
                try {
                    $user->load([
                        'profile:id,user_id,first_name,last_name,gender,recommend_tutor,intro_video,native_language,verified_at,slug,image,tagline,description,phone_number,price,created_at,updated_at',
                        'roles',
                        'userWallet:id,user_id,amount'
                    ]);
                    \Log::info('Relaciones cargadas sin address para usuario: ' . $user->id);
                } catch (\Exception $e2) {
                    \Log::error('Error crítico cargando relaciones: ' . $e2->getMessage());
                    return $this->error('Error interno del servidor', null, 500);
                }
            }


            // Sesión móvil permanente (sin caducidad de 7 días); conserva hasta 5 dispositivos activos por cuenta
            $keepTokenIds = $user->tokens()
                ->where('name', 'lernen')
                ->orderByDesc('id')
                ->limit(4)
                ->pluck('id');
            if ($keepTokenIds->isNotEmpty()) {
                $user->tokens()
                    ->where('name', 'lernen')
                    ->whereNotIn('id', $keepTokenIds)
                    ->delete();
            }
            $success['token']   =  $user->createToken('lernen', ['*'], null)->plainTextToken;
            
            $success['user']    =  new UserResource($user);
            if (!empty($user->email_verified_at)) {
                return $this->success($success, __('api.user_login_successfully'));
            } else {
                return $this->error(__('api.user_not_verified'), $success);
            }

        } else {
            return $this->error(__('api.credentials_not_matched'));
        }
    }

     /**
     * Resend Email
     *
     * @return \Illuminate\Http\Response
     */

    public function resendEmail() {

        $registerService  = new RegisterService();
        $user             = Auth::user();
        $response         = $registerService->sendEmailVerificationNotification($user);
        if ($response) {
            return $this->success(message: __('api.email_send_successfully'));
        }
    }

    /**
     *  resetEmailPassword
     *  @return \Illuminate\Http\Response
     */

    public function resetEmailPassword(Request $request) {
        $response = isDemoSite();
        if( $response ){
            return $this->error(data: null,message: __('general.demosite_res_txt'),code: Response::HTTP_FORBIDDEN);
        }
        $request->validate([
            'email' => 'required|email',
        ]);
        $registerService  = new RegisterService();
        $response         = $registerService->sendPasswordResetLink($request);
        if(empty($response['success'])){
            return $this->error(message: __($response['message']));
        }
        return $this->success(message: __($response['message']));
    }


    /**
     * Reset Password
     *
     * @return \Illuminate\Http\Response
     */

    public function resetPassword(ResetPasswordRequest $request) {

        $response = isDemoSite();
        if( $response ){
            return $this->error(data: null,message: __('general.demosite_res_txt'),code: Response::HTTP_FORBIDDEN);
        }
        
        $registerService  = new RegisterService();
        $response = $registerService->resetPassword($request);

        if (empty($response['success'])) {
            return $this->error(message: __($response['message']));
        } else {
            return $this->success(message: __($response['message']));
        }
    }

    /**
     * Historia 5: Envía código numérico de 6 dígitos para restablecer contraseña 100% dentro de la app.
     */
    public function sendPasswordResetCode(Request $request)
    {
        if (isDemoSite()) {
            return $this->error(data: null, message: __('general.demosite_res_txt'), code: Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $expiresInMinutes = 15;
            $otpKey = 'otp:' . strtolower($user->email);

            \Illuminate\Support\Facades\DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $otpKey],
                [
                    'token' => \Illuminate\Support\Facades\Hash::make($code),
                    'created_at' => now(),
                ]
            );

            $profile = \Illuminate\Support\Facades\DB::table('profiles')
                ->where('user_id', $user->id)
                ->first(['first_name', 'last_name']);
            $userName = trim(($profile->first_name ?? '') . ' ' . ($profile->last_name ?? ''));
            if ($userName === '') {
                $userName = $user->name ?: 'usuario';
            }

            try {
                \Illuminate\Support\Facades\Mail::send(
                    [
                        'html' => 'emails.password-reset-code',
                        'text' => 'emails.password-reset-code-text',
                    ],
                    [
                        'userName' => $userName,
                        'userEmail' => $user->email,
                        'code' => $code,
                        'expiresInMinutes' => $expiresInMinutes,
                    ],
                    function ($message) use ($user) {
                        $message->to($user->email)
                            ->subject('Tu código para restablecer contraseña - ClassGo');
                        $message->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
                    }
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('sendPasswordResetCode mail error', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'No se pudo enviar el correo en este momento. Intenta nuevamente.',
                ], 500);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Si el correo está registrado, enviamos un código de 6 dígitos a tu bandeja.',
            'expires_in_minutes' => 15,
        ]);
    }

    /**
     * Historia 5: Valida el código de 6 dígitos y actualiza la contraseña 100% dentro de la app.
     */
    public function resetPasswordWithCode(Request $request)
    {
        if (isDemoSite()) {
            return $this->error(data: null, message: __('general.demosite_res_txt'), code: Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'email' => 'required|email',
            'code' => 'required|digits:6',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = \App\Models\User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Código inválido o expirado.',
            ], 422);
        }

        $otpKey = 'otp:' . strtolower($user->email);
        $record = \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->where('email', $otpKey)
            ->first();

        if (!$record || empty($record->created_at)) {
            return response()->json([
                'success' => false,
                'message' => 'Código inválido o expirado. Solicita uno nuevo.',
            ], 422);
        }

        $createdAt = \Carbon\Carbon::parse($record->created_at);
        if ($createdAt->lt(now()->subMinutes(15))) {
            \Illuminate\Support\Facades\DB::table('password_reset_tokens')
                ->where('email', $otpKey)
                ->delete();

            return response()->json([
                'success' => false,
                'message' => 'El código expiró. Solicita un código nuevo.',
            ], 422);
        }

        if (!\Illuminate\Support\Facades\Hash::check($validated['code'], $record->token)) {
            return response()->json([
                'success' => false,
                'message' => 'El código ingresado no es correcto. Si pediste otro código, usa el correo más reciente.',
            ], 422);
        }

        $user->password = \Illuminate\Support\Facades\Hash::make($validated['password']);
        $user->save();

        \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->whereIn('email', [$otpKey, $user->email, strtolower($user->email)])
            ->delete();

        // Seguridad: revocar sesiones previas en otros dispositivos tras restablecer contraseña
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Contraseña actualizada correctamente. Ya puedes iniciar sesión.',
        ]);
    }

    /**
     *  Logout
     *  @return \Illuminate\Http\Response
     */

    public function logout(Request $request) {
       $currentToken = $request->user()?->currentAccessToken();
       if ($currentToken && method_exists($currentToken, 'delete')) {
           $currentToken->delete();
       }
       return $this->success(message: __('api.user_logout_successfully'));
    }

    /**
     * Verifica de forma ligera si la sesión móvil sigue vigente y la cuenta está activa.
     * Usado por SessionGuard al arrancar la app (nunca cierra sesión por error de red, solo 401).
     */
    public function sessionStatus(Request $request)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'ok' => false,
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $rawStatus = \Illuminate\Support\Facades\DB::table('users')
            ->where('id', $user->id)
            ->value('status');
        if ($rawStatus !== null && (int) $rawStatus === 0) {
            $currentToken = $user->currentAccessToken();
            if ($currentToken && method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            }
            return response()->json([
                'ok' => false,
                'code' => 'account_inactive',
                'message' => 'Cuenta inactiva.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return response()->json([
            'ok' => true,
            'user_id' => (int) $user->id,
            'role' => $user->hasRole('tutor') ? 'tutor' : ($user->hasRole('admin') ? 'admin' : 'student'),
            'active' => true,
        ]);
    }

    public function updateFcmToken(Request $request)
    {
        $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'fcm_token' => 'required|string',
            'platform' => 'nullable|string|max:20',
            'app_version' => 'nullable|string|max:30',
        ]);

        $authUser = $request->user('sanctum') ?? $request->user();
        $resolvedUserId = $authUser ? (int) $authUser->id : $request->input('user_id');

        $attributes = ['user_id' => $resolvedUserId];

        if (\Illuminate\Support\Facades\Schema::hasColumn('fcm_tokens', 'last_refreshed_at')) {
            $attributes['last_refreshed_at'] = now();
        }
        if ($request->filled('platform') && \Illuminate\Support\Facades\Schema::hasColumn('fcm_tokens', 'platform')) {
            $attributes['platform'] = strtolower(trim((string) $request->input('platform')));
        }
        if ($request->filled('app_version') && \Illuminate\Support\Facades\Schema::hasColumn('fcm_tokens', 'app_version')) {
            $attributes['app_version'] = trim((string) $request->input('app_version'));
        }

        $tokenValue = trim((string) $request->fcm_token);

        try {
            \App\Models\FcmToken::updateOrCreate(
                ['token' => $tokenValue],
                $attributes
            );
        } catch (\Illuminate\Database\QueryException $e) {
            // Manejo seguro de carrera concurrente (ej. splash + login simultáneos con el mismo token único)
            \App\Models\FcmToken::where('token', $tokenValue)->update($attributes);
        }

        \Log::info('AuthController::updateFcmToken actualizado', [
            'user_id' => $resolvedUserId,
            'platform' => $attributes['platform'] ?? null,
            'app_version' => $attributes['app_version'] ?? null,
            'token_hash' => substr(sha1($tokenValue), 0, 10),
        ]);

        if (!\App\Services\FcmService::isTopicBlockedInCurrentEnv('mass_notification')) {
            try {
                $fcmService = app(\App\Services\FcmService::class);
                $fcmService->subscribeToTopic('mass_notification', $tokenValue);
            } catch (\Throwable $e) {
                \Log::warning('No se pudo suscribir token al topic mass_notification', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json(['message' => 'FCM token actualizado correctamente']);
    }

    public function detachFcmToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required|string',
        ]);

        // Desvincular del usuario para detener alertas personales, manteniendo el dispositivo elegible para promociones
        $updated = \App\Models\FcmToken::where('token', $request->fcm_token)
            ->update(['user_id' => null]);

        \Log::info('FCM token detach request', [
            'fcm_token' => substr($request->fcm_token, 0, 20) . '...',
            'detached' => $updated
        ]);

        return response()->json(['message' => 'FCM token desvinculado correctamente']);
    }

    /**
     * Verifica el correo electrónico vía API (para app y web)
     * @return \Illuminate\Http\Response
     */
    public function verifyEmail(Request $request)
    {
        $id = $request->query('id');
        $hash = $request->query('hash');
        if (!$id || !$hash) {
            return $this->error(message: 'Parámetros inválidos.');
        }
        $user = \App\Models\User::find($id);
        if (!$user) {
            return $this->error(message: 'Usuario no encontrado.');
        }
        if (!hash_equals($hash, sha1($user->email))) {
            return $this->error(message: 'Hash inválido.');
        }
        $alreadyVerified = (bool) $user->email_verified_at;
        if (!$alreadyVerified) {
            $user->email_verified_at = now();
            $user->save();
        }
        // Generar token de acceso permanente (móvil)
        $token = $user->createToken('classgoapp', ['*'], null)->plainTextToken;
        return response()->json([
            'status' => true,
            'token' => $token,
            'user' => new \App\Http\Resources\UserResource($user),
            'message' => $alreadyVerified ? 'El correo ya estaba verificado.' : 'Correo verificado correctamente.'
        ]);
    }

    /**
     * Actualiza la disponibilidad del tutor para tutorías
     * @return \Illuminate\Http\Response
     */
    public function updateTutoringAvailability(Request $request)
    {
        $request->validate([
            'available_for_tutoring' => 'required|boolean',
        ]);

        $user = $request->user() ?? Auth::user();
        if (!$user) {
            return $this->error(message: 'No autenticado.', code: Response::HTTP_UNAUTHORIZED);
        }

        // Verificar que el usuario sea tutor
        if (!$user->hasRole('tutor')) {
            return $this->error(message: 'Solo los tutores pueden cambiar su disponibilidad.', code: Response::HTTP_FORBIDDEN);
        }

        // Regla D3: bloquear activar disponibilidad si falta o caducó Google Calendar
        if ((bool) $request->available_for_tutoring) {
            $calendarStatus = \App\Services\SlotBookingService::getTutorGoogleCalendarStatus((int) $user->id);
            if ($calendarStatus !== 'ok') {
                return response()->json([
                    'status' => false,
                    'google_calendar_required' => true,
                    'google_calendar_status' => $calendarStatus,
                    'message' => $calendarStatus === 'needs_reconnect'
                        ? 'Tu conexión con Google Calendar expiró. Reconéctala antes de activar tu disponibilidad.'
                        : 'Debes conectar tu Google Calendar antes de activar tu disponibilidad.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $user->available_for_tutoring = (bool) $request->available_for_tutoring;
        $user->save();

        return $this->success(
            data: new UserResource($user),
            message: $request->available_for_tutoring 
                ? 'Disponibilidad activada correctamente.' 
                : 'Disponibilidad desactivada correctamente.'
        );
    }
}
