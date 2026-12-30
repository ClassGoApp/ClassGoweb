<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingDetailController;
use App\Http\Controllers\Api\TaxonomiesController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\CertificationController;
use App\Http\Controllers\Api\EducationController;
use App\Http\Controllers\Api\ExperienceController;
use App\Http\Controllers\Api\AccountSettingController;
use App\Http\Controllers\Api\FavouriteTutorController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\OptionBuilderController;
use App\Http\Controllers\Api\IdentityController;
use App\Http\Controllers\Api\CartController;
use Symfony\Component\HttpFoundation\Response;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PayoutController;
use App\Http\Controllers\Api\QrPayoutController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\TutorController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\SubjectSlotController;
use App\Http\Controllers\Api\AlianzaController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\SubjectController;
use App\Http\Controllers\Api\UserSubjectController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\BookingStatusController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\GoogleCalendarController;
use App\Http\Controllers\Api\UserCouponController;
use App\Http\Controllers\Api\SubjectPickerController;
use App\Http\Controllers\Api\NotificacionController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Api\AttachmentController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('login',                                            [AuthController::class,'login']);
Route::post('register',                                         [AuthController::class,'register']);
Route::post('forget-password',                                  [AuthController::class,'resetEmailPassword']);
Route::post('password/send-code',                               [AuthController::class,'sendPasswordResetCode'])->middleware('throttle:5,1');
Route::post('password/reset-with-code',                         [AuthController::class,'resetPasswordWithCode'])->middleware('throttle:10,1');
Route::get('recommended-tutors',                                [TutorController::class,'getRecommendedTutors']);
Route::get('find-tutors',                                       [TutorController::class,'findTutots']);
Route::get('verified-tutors',                                   [TutorController::class, 'getVerifiedTutorsWithSubjects']);
Route::get('tutor/{slug}',                                      [TutorController::class,'getTutorDetail']);
Route::get('students-list',                                     [StudentController::class,'userList']);
Route::get('student-reviews/{id}',                              [StudentController::class,'getStudentReviews']);
Route::get('tutor-available-slots',                             [TutorController::class,'getTutorAvailableSlots']);
Route::get('slot-detail/{id}',                                  [TutorController::class,'slotDetail']);

Route::apiResource('tutor-education',                           EducationController::class)->only(['show','store','update','destroy']);
Route::apiResource('tutor-experience',                          ExperienceController::class)->only(['show','store','update','destroy']);
Route::apiResource('tutor-certification',                       CertificationController::class)->only(['show','store','destroy']);

// Endpoints nuevos para móvil: categoría/materia/tutor
Route::get('subject-groups', [UserSubjectController::class, 'getSubjectGroups']);
Route::get('subject-groups/{groupId}/subjects', [UserSubjectController::class, 'getSubjectsByGroup']);
Route::get('tutor-subjects/available', [UserSubjectController::class, 'getAvailableSubjects']);
Route::get('users/{userId}/subjects', [UserSubjectController::class, 'index']);

Route::apiResource('tutor-subjects',                            UserSubjectController::class)->only(['index','show']);

// Rutas adicionales para gestión de materias de tutores (lectura)
Route::get('tutor-subjects/groups', [UserSubjectController::class, 'getSubjectGroups']);
Route::get('tutor-subjects/groups/{groupId}/subjects', [UserSubjectController::class, 'getSubjectsByGroup']);
Route::get('tutor-subjects/available', [UserSubjectController::class, 'getAvailableSubjects']);

// Ruta de diagnóstico de salud básica de API (solo lectura)
Route::get('test-api', function() {
    return response()->json([
        'success' => true,
        'message' => 'API funcionando correctamente',
        'timestamp' => now()
    ]);
});

// ===== USER COUPONS ROUTES =====
Route::get('user-coupons', [UserCouponController::class, 'getUserCoupons']);
Route::get('user-coupons/{id}', [UserCouponController::class, 'getUserCoupon']);
Route::put('user-coupons/update-quantity', [UserCouponController::class, 'updateUserCouponQuantity']);

Route::get('countries',                                     [TaxonomiesController::class,'getCountries']);
Route::get('languages',                                     [TaxonomiesController::class,'getLanguages']);
Route::get('states',                                        [TaxonomiesController::class,'getStates']);
Route::get('subject-slots', [SubjectSlotController::class, 'getUserSubjectSlots']);

Route::middleware('auth:sanctum')->group(function () {

    Route::get('upcoming-bookings',                             [BookingController::class,'getUpComingBooking']);
    Route::post('tutor-certification/{id}',                     [CertificationController::class,'update']);
    Route::post('reset-password',                               [AuthController::class,'resetPassword']);
    Route::post('update-password/{id}',                         [AccountSettingController::class,'updatePassword']);
    Route::post('timezone/{id}',                                [AccountSettingController::class,'updateTimezone']);
    Route::get('timezone/{id}',                                 [AccountSettingController::class,'getTimezone']);
    Route::post('send-message/{recipientId}',                   [StudentController::class,'sendMessage']);
    Route::post('resend-email',                                  [AuthController::class,'resendEmail']);
    Route::post('logout',                                       [AuthController::class,'logout']);
    Route::get('session/status',                                [AuthController::class,'sessionStatus']);
    Route::apiResource('favourite-tutors',                      FavouriteTutorController::class)->only('index', 'update');
    Route::post('profile-settings/{id}',                        [ProfileController::class,'updateProfile']);
    Route::get('profile-settings/{id}',                         [ProfileController::class,'getProfile']);
    Route::post('/accept-terms',                                [HomeController::class, 'acceptTerms']);

    Route::apiResource('identity-verification',                 IdentityController::class)->only(['show','destroy','store']);
    Route::get('invoices',                                      [InvoiceController::class,'getInvoices']);
    Route::apiResource('billing-detail',                        BillingDetailController::class)->only(['show', 'update','store']);
    
    Route::get('tutor-payouts/{id}',                            [PayoutController::class,'getPayoutHistory']);
    Route::get('my-earning/{id}',                               [PayoutController::class,'getEarning']);
    Route::get('earning-detail',                                [PayoutController::class,'getEarningDetail']);
    Route::post('user-withdrawal',                              [PayoutController::class,'userWithdrawal']);
    Route::get('payout-status',                                 [PayoutController::class,'getPayoutStatus']);
    Route::post('payout-status',                                [PayoutController::class,'updateStatus']);
    Route::post('payout-method',                                [PayoutController::class,'addPayoutMethod']);
    Route::Delete('payout-method',                              [PayoutController::class,'removePayoutMethod']);
    Route::apiResource('booking-cart',                          CartController::class);
    Route::post('checkout',                                     [CheckoutController::class,'addCheckoutDetails']);

    // Route::get('reviews', [ReviewController::class, 'index']);
    // Route::get('reviews/received', [ReviewController::class, 'getReceivedReviews']);
    // Route::get('reviews/given', [ReviewController::class, 'getUserReviews']);
    // Route::post('reviews', [ReviewController::class, 'store']);
    // Route::get('reviews/{id}', [ReviewController::class, 'show']);
    // Route::put('reviews/{id}', [ReviewController::class, 'update']);
    // Route::delete('reviews/{id}', [ReviewController::class, 'destroy']);
    // Route::get('reviews/stats/{userId}', [ReviewController::class, 'getStats']);
    
    // TUTORIA INSTANTANEA
    // 1. Cargar datos iniciales
    Route::get('/subject-groups/categorias-materias', [SubjectPickerController::class, 'categoriasMaterias']);
    
    // 2. El Radar (Batches) - Creación, Estado y Correos
    Route::post('/batches/start', [SubjectPickerController::class, 'start']);
    Route::post('/batches/send-emails', [SubjectPickerController::class, 'sendBatchEmails']);
    Route::get('/batches/active', [SubjectPickerController::class, 'active']);
    Route::get('/batches/{batch}/status', [SubjectPickerController::class, 'status']);
    Route::get('/batches/{batch}/accepted-tutors', [SubjectPickerController::class, 'acceptedTutors']);

    // 3. Reserva (Elegir al tutor)
    Route::post('/batches/{batch}/reserve', [SubjectPickerController::class, 'reserveTutor']);
    Route::post('/batches/{batch}/cancel', [SubjectPickerController::class, 'cancelBatch']);

    // 4. Pago, Estado y Reunión (Bookings)
    Route::post('/bookings/{booking}/receipt', [SubjectPickerController::class, 'studentUploadReceipt']);
    Route::get('/bookings/{booking}/status', [SubjectPickerController::class, 'studentBookingStatus']);
    Route::get('/bookings/{booking}/meet', [SubjectPickerController::class, 'studentMeet']);

    // 5. Tutoría Directa (Horario Personalizado 1-a-1)
    Route::post('solicitar-tutor', [BookingController::class, 'solicitarTutor']);
    Route::get('tutor-requests', [BookingController::class, 'listTutorRequests']);

    // 6. Reservas, Slots, Estados, Perfil y Métodos QR (protegidos con auth:sanctum)
    Route::post('slot-bookings', [BookingController::class, 'storeSlotBooking']);
    Route::post('test-payment-upload', [BookingController::class, 'storePaymentSlotBooking']);
    Route::get('user/bookings', [BookingController::class, 'getUpComingBooking']);

    Route::post('booking/change-to-cursando', [BookingStatusController::class, 'changeToCursando']);
    Route::post('booking/change-to-aceptado', [BookingStatusController::class, 'changeToAceptado']);

    Route::post('tutor/slots', [SubjectSlotController::class, 'createUserSubjectSlot']);
    Route::delete('tutor/slots', [SubjectSlotController::class, 'deleteUserSubjectSlot']);
    Route::post('/tutor/waitlist/accept', [SubjectPickerController::class, 'acceptWaitlist']);
    Route::post('tutor/availability', [AuthController::class, 'updateTutoringAvailability']);
    Route::put('user/{id}/tutoring-availability', [TutorController::class, 'updateTutoringAvailability']);

    Route::post('users/{userId}/subjects', [UserSubjectController::class, 'store']);
    Route::apiResource('tutor-subjects', UserSubjectController::class)->only(['store','update','destroy']);
    Route::delete('tutor/{tutor_id}/subjects/{subject_id}', [UserSubjectController::class, 'removeTutorSubject']);

    Route::post('qr-payout-methods', [QrPayoutController::class, 'storeQrPayoutMethod']);
    Route::post('qr-payout-methods/{user_id}/update', [QrPayoutController::class, 'updateQrPayoutMethod']);
    Route::delete('qr-payout-methods/{user_id}', [QrPayoutController::class, 'deleteQrPayoutMethod']);

    Route::post('user/{id}/profile-image', [ProfileController::class, 'updateProfileImage']);
    Route::post('user/{id}/profile-files', [ProfileController::class, 'updateUserProfileFiles']);
    Route::delete('user/{id}/profile-video', [ProfileController::class, 'deleteProfileVideo']);
    Route::put('user/{id}/profile', [ProfileController::class, 'updateUserProfile']);
    Route::post('user/{id}/profile-price', [ProfileController::class, 'updateProfilePrice']);

    Route::post('favourites/{studentId}/{tutorId}/add', [FavouriteTutorController::class, 'addToFavourite']);
    Route::delete('favourites/{studentId}/{tutorId}/remove', [FavouriteTutorController::class, 'removeFromFavourite']);
});

// Rutas administrativas de notificaciones push masivas (solo admin autenticado)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::post('notify-tutors', [NotificacionController::class, 'enviarATutores']);
    Route::post('notify-all', [NotificacionController::class, 'enviarNotificacionGenerica']);
    Route::post('notify-massive', [NotificacionController::class, 'enviarNotificacionMasiva']);
});

// Ruta para material de apoyo (attachments) 
Route::middleware('auth:sanctum')->group(function () {
    Route::get('bookings/{bookingId}/attachments',            [AttachmentController::class, 'index']);
    Route::post('bookings/{bookingId}/attachments',           [AttachmentController::class, 'store']);
    Route::put('attachments/{attachmentId}',                  [AttachmentController::class, 'update']);
    Route::delete('attachments/{attachmentId}',               [AttachmentController::class, 'destroy']);
    Route::get('attachments/{attachmentId}/download',         [AttachmentController::class, 'download']);
});
// Ruta para obtener el tiempo disponible del tutor (lectura pública)
Route::get('tutor/{id}/available-slots', [\App\Http\Controllers\Api\SubjectSlotController::class, 'getTutorAvailableSlots']);
Route::post('tutor/{id}/slots-for-date', [\App\Http\Controllers\Api\SubjectSlotController::class, 'getStlotTutorForDate']);

Route::get('country-states',                                    [TutorController::class,'getStates']);
// Route::get('subject-groups',                                   [BookingController::class,'getSubjectGroups']);
Route::get('subjects',                                         [BookingController::class,'getSubjects']);

Route::get('settings',                                         [OptionBuilderController::class, 'getOpSettings']);
Route::get('alianzas',                                          [AlianzaController::class, 'index']);
Route::get('team',                                              [TeamController::class, 'index']);
Route::get('all-subjects', [SubjectController::class, 'index']);
Route::get('subjects-institution',                              [SubjectController::class, 'getSubjectsInstitution']);

// Lectura pública de QR del tutor para flujo de pago (escritura protegida con auth:sanctum arriba)
Route::get('qr-payout-methods/{user_id}',                      [QrPayoutController::class,'getQrPayoutMethods']);
Route::get('qr-payout-methods/{user_id}/{id}',                  [QrPayoutController::class,'getQrPayoutMethod']);
Route::get('verified-tutors-photos', [\App\Http\Controllers\Api\TutorController::class, 'getVerifiedTutorsPhotos']);
Route::get('tutor/{id}/instant-slots', [\App\Http\Controllers\Api\TutorController::class, 'getInstantSlots']);

Route::get('reviews', [ReviewController::class, 'index']);
Route::get('reviews/received', [ReviewController::class, 'getReceivedReviews']);
Route::get('reviews/given', [ReviewController::class, 'getUserReviews']);
Route::post('reviews', [ReviewController::class, 'store'])->middleware('auth:sanctum');
Route::get('reviews/{id}', [ReviewController::class, 'show']);
Route::put('reviews/{id}', [ReviewController::class, 'update'])->middleware('auth:sanctum');
Route::delete('reviews/{id}', [ReviewController::class, 'destroy'])->middleware('auth:sanctum');
Route::get('reviews/stats/{userId}', [ReviewController::class, 'getStats']);

// Ruta para obtener las tutorías de un usuario por su id
Route::get('user/{id}/bookings', [\App\Http\Controllers\Api\BookingController::class, 'getUserBookingsById']);

// FCM token (soporta registro de invitado sin sesión + vinculación automática con Bearer Sanctum si está logueado)
Route::post('update-fcm-token', [AuthController::class, 'updateFcmToken']);
Route::post('detach-fcm-token', [AuthController::class, 'detachFcmToken']);
Route::get('verify-email', [AuthController::class, 'verifyEmail']);

// Ruta para obtener solo tutores disponibles (available_for_tutoring = 1)
Route::get('available-tutors', [TutorController::class, 'getAvailableTutors']);

// Estadísticas públicas para el home de la app móvil
Route::get('stats', [HomeController::class, 'stats']);

// Ruta para obtener un tutor disponible para una materia específica
Route::get('tutor-for-subject/{subject_id}', [TutorController::class, 'getTutorForSubject']);

Route::get('user/{id}/profile-image', [ProfileController::class, 'getProfileImage']);

Route::get('subject/{id}/name', [SubjectController::class, 'getSubjectName']);

// Lectura de favoritos del estudiante (escritura protegida con auth:sanctum arriba)
Route::get('favourites/{userId}', [FavouriteTutorController::class, 'getFavouriteUsers']);

// ===== GOOGLE AUTHENTICATION ROUTES =====
Route::prefix('auth/google')->group(function () {
    Route::get('url', [GoogleAuthController::class, 'getGoogleAuthUrl']);
    Route::post('callback', [GoogleAuthController::class, 'handleGoogleCallback']);
    Route::post('disconnect', [GoogleAuthController::class, 'disconnectGoogle'])->middleware('auth:sanctum');
    Route::post('/', [GoogleAuthController::class, 'loginWithGoogleIdToken']);
});

// ===== GOOGLE CALENDAR ROUTES =====
// Ruta pública para el callback de Google (sin middleware auth)
Route::get('google-calendar/callback', [GoogleCalendarController::class, 'handleCallback']);

Route::prefix('google-calendar')->middleware('auth:sanctum')->group(function () {
    Route::get('auth-url', [GoogleCalendarController::class, 'getAuthUrl']);
    Route::get('native-config', [GoogleCalendarController::class, 'getNativeConfig']);
    Route::post('connect', [GoogleCalendarController::class, 'connectCalendar']);
    Route::post('connect-native', [GoogleCalendarController::class, 'connectNative']);
    Route::get('status', [GoogleCalendarController::class, 'getConnectionStatus']);
    Route::post('events', [GoogleCalendarController::class, 'createEvent']);
    Route::delete('events/{eventId}', [GoogleCalendarController::class, 'deleteEvent']);
    Route::post('disconnect', [GoogleCalendarController::class, 'disconnect']);
});

// Rutas de negociación de horario personalizado (Ping-Pong) para Móvil
Route::get('solicitud-clase/{token}', [BookingController::class, 'showNegotiation']);
Route::post('solicitud-clase/{token}/rechazar', [BookingController::class, 'rejectNegotiation']);
Route::post('solicitud-clase/{token}/contraofertar', [BookingController::class, 'counterNegotiation']);
Route::post('solicitud-clase/{token}/aceptar', [BookingController::class, 'acceptNegotiation']);
Route::get('get-counter/{token}', [BookingController::class, 'getCounterDetails']);

Route::fallback(function () {
    return response()->json([
        'message' => __('general.api_url_not_found'),
    ], Response::HTTP_NOT_FOUND);
});

Route::get('/acceptWaitlist', [SubjectPickerController::class, 'acceptWaitlist'])->name('tutor.accept');