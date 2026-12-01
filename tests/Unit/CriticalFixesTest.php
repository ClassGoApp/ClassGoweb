<?php

namespace Tests\Unit;

use App\Jobs\SendNotificationJob;
use App\Notifications\EmailNotification;
use App\Services\FcmService;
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

        $android = $service->buildAndroidConfig();
        $apns = $service->buildApnsConfig();

        $this->assertInstanceOf(AndroidConfig::class, $android);
        $this->assertInstanceOf(ApnsConfig::class, $apns);

        $androidArray = $android->jsonSerialize();
        $apnsArray = $apns->jsonSerialize();

        $this->assertSame('high', $androidArray['priority']);
        $this->assertSame('classgo_notifications', $androidArray['notification']['channel_id']);
        $this->assertSame('10', $apnsArray['headers']['apns-priority']);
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
}
