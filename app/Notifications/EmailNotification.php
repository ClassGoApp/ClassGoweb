<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class EmailNotification extends Notification //implements ShouldQueue
{
    use Queueable;

    public $template;
    public $emailSetting;
    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct($template) {
        $this->template = $template;
        $this->emailSetting = setting('_email');
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable) {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable) {
        $mail = (new MailMessage);

        $defaultFrom = config('mail.from.address');
        $defaultName = config('mail.from.name', config('app.name', 'ClassGo'));
        $settingEmail = $this->emailSetting['sender_email'] ?? null;
        $settingName = $this->emailSetting['sender_name'] ?? $defaultName;

        // Mantener alineación SPF/DKIM/DMARC: solo usar sender_email en From si coincide el dominio con MAIL_FROM_ADDRESS
        if (!empty($settingEmail) && !empty($defaultFrom) && $defaultFrom !== 'hello@example.com') {
            $settingDomain = strtolower(substr(strrchr($settingEmail, '@') ?: '', 1));
            $defaultDomain = strtolower(substr(strrchr($defaultFrom, '@') ?: '', 1));

            if ($settingDomain !== '' && $settingDomain === $defaultDomain) {
                $mail->from($settingEmail, $settingName ?: $defaultName);
            } else {
                $mail->from($defaultFrom, $settingName ?: $defaultName);
                $mail->replyTo($settingEmail, $settingName ?: $defaultName);
            }
        } elseif (!empty($settingEmail) && !empty($settingName)) {
            $mail->from($settingEmail, $settingName);
        }

        if (!empty($this->template['subject']))
            $mail->subject($this->template['subject']);

        $mail->withSymfonyMessage(function ($message) {
            $message->getHeaders()->addTextHeader('X-Auto-Response-Suppress', 'OOF, AutoReply');
        });

        $viewData = [
            'greeting'      => $this->template['greeting'] ?? '',
            'content'       => $this->template['content'] ?? '',
            'signature'     => $this->emailSetting['sender_signature'] ?? '',
            'copyright'     => $this->emailSetting['footer_text'] ?? '',
        ];

        return $mail
            ->view('emails.template', $viewData)
            ->text('emails.template-text', $viewData);
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable) {
        return [
            //
        ];
    }
}
