(() => {
    'use strict';

    const form = document.querySelector('[data-result-refresh]');
    if (!form) return;

    const button = form.querySelector('button');
    const status = form.querySelector('[role="status"]');

    form.addEventListener('submit', () => {
        button.disabled = true;
        status.textContent = 'Memuat status dan hasil analisis…';
    });

    window.addEventListener('pageshow', () => {
        button.disabled = false;
        status.textContent = '';
    });
})();
