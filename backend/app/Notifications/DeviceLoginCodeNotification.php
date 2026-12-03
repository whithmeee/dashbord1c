<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class DeviceLoginCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        private readonly string $login,
        private readonly string $accountType,
        private readonly int $lifetimeMinutes,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Подтверждение входа с нового устройства')
            ->line('Вход в Osminog · '.$this->login.' ('.$this->accountType.').')
            ->line('Код подтверждения: '.$this->code)
            ->line('Срок действия кода — '.$this->lifetimeMinutes.' минут.')
            ->line('Передайте код только после того, как подтвердили запрос на вход у пользователя.');
    }
}
