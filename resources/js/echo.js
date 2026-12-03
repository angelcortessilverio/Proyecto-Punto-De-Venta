import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/**
 * Sockets con Laravel Reverb. Si no está configurado o el servidor no corre,
 * la página sigue funcionando con la consulta periódica (window.tiempoReal.conectado = false).
 */
window.Pusher = Pusher;
window.tiempoReal = { conectado: false };

try {
    if (import.meta.env.VITE_REVERB_APP_KEY) {
        window.Echo = new Echo({
            broadcaster: 'reverb',
            key: import.meta.env.VITE_REVERB_APP_KEY,
            wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
            wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
            wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
            forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
            enabledTransports: ['ws', 'wss'],
            // La ruta de autorización vive junto a la app (sirve aunque esté en una subcarpeta como en WAMP).
            authEndpoint: (document.querySelector('meta[name=base-url]')?.content ?? '') + '/broadcasting/auth',
        });
        window.Echo.connector.pusher.connection.bind('state_change', ({ current }) => {
            window.tiempoReal.conectado = current === 'connected';
            window.dispatchEvent(new CustomEvent('tiempo-real', { detail: { conectado: window.tiempoReal.conectado } }));
        });
    }
} catch (e) {
    console.warn('Tiempo real no disponible; se usa consulta periódica.', e);
}

/** Suscribe a un canal privado sin fallar si no hay sockets. */
window.escuchar = (canal, alRecibir) => {
    try {
        window.Echo?.private(canal).listen('.aviso', alRecibir);
    } catch (e) { /* sin sockets */ }
};
