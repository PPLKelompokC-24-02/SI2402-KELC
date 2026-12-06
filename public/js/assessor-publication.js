(() => {
    'use strict';

    const modal = document.querySelector('[data-publish-modal]');
    const openBtn = document.querySelector('[data-open-publish-modal]');
    const closeBtns = document.querySelectorAll('[data-close-publish-modal]');
    const publishForm = document.querySelector('[data-confirm-publish-form]');
    const confirmBtn = document.querySelector('[data-confirm-publish-btn]');

    if (!modal || !openBtn) return;

    const openModal = () => {
        if (typeof modal.showModal === 'function') {
            if (!modal.open) modal.showModal();
        } else {
            modal.setAttribute('open', 'open');
        }
    };

    const closeModal = () => {
        if (typeof modal.close === 'function') {
            if (modal.open) modal.close();
        } else {
            modal.removeAttribute('open');
        }
        openBtn.focus();
    };

    openBtn.addEventListener('click', openModal);

    closeBtns.forEach((btn) => {
        btn.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });

    if (publishForm && confirmBtn) {
        publishForm.addEventListener('submit', () => {
            confirmBtn.disabled = true;
            confirmBtn.setAttribute('aria-disabled', 'true');
            confirmBtn.textContent = 'Memublikasikan...';
        });
    }
})();
