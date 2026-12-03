<?php

namespace Tests\Unit;

use App\Jobs\SendNotificationJob;
use App\Notifications\EmailNotification;
use App\Services\FcmService;
use App\Services\SlotBookingService;
use Illuminate\Notifications\AnonymousNotifiable;
use Kreait\Firebase\Messaging\AndroidConfig;
use Kreait\Firebase\Messaging\ApnsConfig;
use ReflectionClass;
use Tests\TestCase;

class CriticalFixesTest extends TestCase
{
    public function test_fcm_normalize_data_converts_all_values_to_strings(): void
    {
        $reflection = new ReflectionClass(FcmService::class);
        $service = $reflection->newInstanceWithoutConstructor();

        $normalized = $service->normalizeData([
            'booking_id' => 123,
            'is_free' => true,
            'empty' => null,
            'meta' => ['a' => 1],
            'type' => 'booking_accepted',
        ]);

        foreach ($normalized as $key => $value) {
            $this->assertIsString($key);
            $this->assertIsString($value);
        }

        $this->assertSame('123', $normalized['booking_id']);
        $this->assertSame('true', $normalized['is_free']);
        $this->assertSame('', $normalized['empty']);
        $this->assertSame('{"a":1}', $normalized['meta']);
        $this->assertSame('booking_accepted', $normalized['type']);
    }

    public function test_fcm_android_and_apns_configs_have_high_priority(): void
    {
        $reflection = new ReflectionClass(FcmService::class);
        $service = $reflection->newInstanceWithoutConstructor();

        config(['services.firebase.android_channel_id' => null]);

        $androidWithoutChannel = $service->buildAndroidConfig();
        $apns = $service->buildApnsConfig();

        $this->assertInstanceOf(AndroidConfig::class, $androidWithoutChannel);
        $this->assertInstanceOf(ApnsConfig::class, $apns);

        $androidArray = $androidWithoutChannel->jsonSerialize();
        $apnsArray = $apns->jsonSerialize();

        $this->assertSame('high', $androidArray['priority']);
        $this->assertArrayNotHasKey('channel_id', $androidArray['notification']);
        $this->assertSame('FLUTTER_NOTIFICATION_CLICK', $androidArray['notification']['click_action']);
        $this->assertSame('10', $apnsArray['headers']['apns-priority']);

        config(['services.firebase.android_channel_id' => 'classgo_alerts_v2']);

        $androidWithChannel = $service->buildAndroidConfig()->jsonSerialize();
        $this->assertSame('classgo_alerts_v2', $androidWithChannel['notification']['channel_id']);
    }

    public function test_send_notification_job_has_retry_and_backoff_configured(): void
    {
        $job = new SendNotificationJob('registration', 'test@outlook.com', ['userName' => 'Test']);

        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 60, 180], $job->backoff);
    }

    public function test_email_notification_includes_plain_text_and_aligns_from_domain(): void
    {
        config([
            'mail.from.address' => 'no-reply@classgoapp.com',
            'mail.from.name' => 'ClassGo',
        ]);

        $reflection = new ReflectionClass(EmailNotification::class);
        $notification = $reflection->newInstanceWithoutConstructor();
        $notification->template = [
            'subject' => 'Verifica tu cuenta',
            'greeting' => 'Hola Test',
            'content' => '<p>Haz clic <a href="https://classgoapp.com/verify?id=1">aquí</a></p>',
        ];

        $notification->emailSetting = [
            'sender_email' => 'otro@gmail.com',
            'sender_name' => 'Soporte ClassGo',
            'sender_signature' => 'Equipo ClassGo',
            'footer_text' => 'ClassGo 2026',
        ];

        $mailMessage = $notification->toMail(new AnonymousNotifiable());

        $this->assertSame([
            'html' => 'emails.template',
            'text' => 'emails.template-text',
        ], $mailMessage->view);
        $this->assertSame(['no-reply@classgoapp.com', 'Soporte ClassGo'], $mailMessage->from);
        $this->assertSame([['otro@gmail.com', 'Soporte ClassGo']], $mailMessage->replyTo);
    }

    public function test_tutor_request_schedule_normalizes_12h_24h_ranges_and_durations(): void
    {
        // 24h desde web -> rango 12h canónico compatible con Web y Flutter
        $from24h = SlotBookingService::normalizeTutorRequestSchedule('2026-12-10', '15:30', '40 min');
        $this->assertSame('15:30', $from24h['start_time_24h']);
        $this->assertSame('03:30 PM - 04:10 PM', $from24h['formatted_time']);
        $this->assertSame(40, $from24h['duration_minutes']);
        $this->assertSame('40 min', $from24h['duration_label']);

        // Rango 12h + etiqueta móvil desde Flutter -> mantiene 24h PM (no 02:30 AM) y etiqueta estándar
        $fromMobile = SlotBookingService::normalizeTutorRequestSchedule('2026-12-10', '02:30 PM - 03:30 PM', '60 minutos (1h)');
        $this->assertSame('14:30', $fromMobile['start_time_24h']);
        $this->assertSame('02:30 PM - 03:30 PM', $fromMobile['formatted_time']);
        $this->assertSame(60, $fromMobile['duration_minutes']);
        $this->assertSame('1 hora', $fromMobile['duration_label']);

        // Medianoche y mediodía en 12h
        $midnight = SlotBookingService::normalizeTutorRequestSchedule('2026-12-10', '12:00 AM', '20 min');
        $this->assertSame('00:00', $midnight['start_time_24h']);
        $this->assertSame('12:00 AM - 12:20 AM', $midnight['formatted_time']);

        $noon = SlotBookingService::normalizeTutorRequestSchedule('2026-12-10', '12:00 PM', '80 minutos (1h 20m)');
        $this->assertSame('12:00', $noon['start_time_24h']);
        $this->assertSame('12:00 PM - 01:20 PM', $noon['formatted_time']);
        $this->assertSame('1h 20m', $noon['duration_label']);
    }
}
