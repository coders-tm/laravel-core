<?php

namespace Coderstm\Notifications;

use Coderstm\Events\NotificationTriggered;
use Coderstm\Mail\NotificationMail;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Kreait\Firebase\Messaging\CloudMessage;

class BaseNotification extends Notification
{
    use Queueable;

    public $subject;

    public $message;

    public $fromAddress;

    public $fromName;

    public ?string $templateType = null;

    public array $templateData = [];

    public $pushSubject;

    public $pushMessage;

    public $pushImage;

    public $pushData = [];

    /**
     * Unique notification type included in the push data payload so clients
     * can route/parse the message without guessing from the body.
     *
     * Value convention matches notification_templates.type
     * (e.g. "user:booking-canceled").
     */
    public ?string $pushType = null;

    public $pushTopic;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct($subject, $message)
    {
        $this->subject = $subject;
        $this->message = $message;
    }

    /**
     * Create notification from database template
     */
    public static function fromTemplate(string $templateType, array $data = []): ?static
    {
        $template = \Coderstm\Models\Notification::default($templateType);

        if (! $template || ! $template->isActive()) {
            return null;
        }

        $rendered = $template->render($data);

        $notification = new static($rendered['subject'], $rendered['content']);
        $notification->pushType = $templateType;
        $notification->templateType = $templateType;
        $notification->templateData = $data;

        return $notification;
    }

    /**
     * Get unique template type identifier.
     */
    public function getTemplateType(): ?string
    {
        return $this->templateType ?? $this->pushType ?? null;
    }

    /**
     * Get template rendering data payload.
     */
    public function getTemplateData(): array
    {
        return $this->templateData;
    }

    /**
     * Check if notification template is active and enabled in system.
     */
    public function isNotificationEnabled(): bool
    {
        $templateType = $this->getTemplateType() ?? $this->type ?? null;
        if ($templateType) {
            $template = \Coderstm\Models\Notification::default($templateType);
            if ($template && ! $template->isActive()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if (! $this->isNotificationEnabled()) {
            return [];
        }

        event(new NotificationTriggered($this, $notifiable));

        $channels = [];
        $isEmailMasterEnabled = (bool) config('alert.email', true);

        if ($isEmailMasterEnabled && ! empty($notifiable->routeNotificationFor('mail'))) {
            $channels[] = 'mail';
        }

        return apply_filters('notification.channels', $channels, $this, $notifiable);
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): NotificationMail
    {
        return new NotificationMail(
            emailSubject: $this->subject,
            htmlContent: (string) $this->message,
            notifiable: $notifiable,
            fromAddress: $this->fromAddress,
            fromName: $this->fromName ?? config('app.name')
        );
    }

    /**
     * Get the FCM representation of the notification.
     */
    public function toFcm($notifiable): CloudMessage
    {
        return CloudMessage::fromArray([
            'notification' => array_filter([
                'title' => $this->pushSubject,
                'body' => $this->pushMessage,
                'image' => $this->pushImage,
            ]),
            'topic' => $this->pushTopic,
            'data' => array_map(fn ($v) => (string) $v, array_filter(array_merge(
                $this->pushData,
                ['type' => $this->pushType ?? ($this->pushData['type'] ?? null)],
            ))),
        ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
