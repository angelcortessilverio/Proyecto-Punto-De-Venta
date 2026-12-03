import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Chart = Chart;

window.Alpine = Alpine;

/**
 * Lector de código de barras: escribe el código como teclado y manda Enter.
 * En campos con data-scan, Enter no envía el formulario: salta al siguiente campo.
 */
document.addEventListener('keydown', (e) => {
    const el = e.target;
    if (e.key === 'Enter' && el.matches?.('input[data-scan]') && !el.hasAttribute('data-scan-submit')) {
        e.preventDefault();
        const campos = [...el.form.querySelectorAll('input:not([type=hidden]),select,textarea,button')];
        campos[campos.indexOf(el) + 1]?.focus();
    }
});

Alpine.start();

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo';
