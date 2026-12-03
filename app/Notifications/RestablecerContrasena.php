<?php

namespace App\Notifications;

use App\Models\ConfiguracionSitio;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RestablecerContrasena extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $tienda = ConfiguracionSitio::valor('nombre_tienda', config('app.name'));
        $url = route('tienda.password.reset', ['token' => $this->token, 'correo' => $notifiable->correo]);

        return (new MailMessage)
            ->subject("Recupera tu contraseña · {$tienda}")
            ->greeting("Hola, {$notifiable->nombre}")
            ->line('Recibimos una solicitud para cambiar la contraseña de tu cuenta.')
            ->action('Crear nueva contraseña', $url)
            ->line('El enlace vence en 60 minutos.')
            ->line('Si no lo pediste, ignora este correo; tu contraseña no cambia.')
            ->salutation("— {$tienda}");
    }
}
