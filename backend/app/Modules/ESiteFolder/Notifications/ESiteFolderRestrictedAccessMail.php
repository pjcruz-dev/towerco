<?php

declare(strict_types=1);

namespace App\Modules\ESiteFolder\Notifications;

use App\Modules\Tenancy\Support\TenantAppUrlResolver;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ESiteFolderRestrictedAccessMail extends Notification
{
    public function __construct(
        private readonly string $subject,
        private readonly string $line,
        private readonly string $path,
        private readonly string $action,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mailer = (string) config('toweros.notifications_mail_mailer', config('mail.default'));
        $resolver = app(TenantAppUrlResolver::class);
        $brand = $resolver->mailBrandLabel();

        return (new MailMessage)
            ->mailer($mailer)
            ->from((string) config('mail.from.address'), $brand)
            ->subject($resolver->subjectPrefix().' '.$this->subject)
            ->greeting($brand)
            ->line($this->line)
            ->action($this->action, $resolver->urlForCurrentTenant($this->path))
            ->salutation("Regards,\n".$brand);
    }
}
