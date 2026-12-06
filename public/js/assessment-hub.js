(() => {
    'use strict';

    const modal = document.querySelector('[data-submit-modal]');
    const openBtn = document.querySelector('[data-open-submit-modal]');
    const closeBtns = document.querySelectorAll('[data-close-submit-modal]');
    const submitForm = document.querySelector('[data-confirm-submit-form]');
    const confirmBtn = document.querySelector('[data-confirm-submit-btn]');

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

    if (submitForm && confirmBtn) {
        submitForm.addEventListener('submit', () => {
            confirmBtn.disabled = true;
            confirmBtn.setAttribute('aria-disabled', 'true');
            confirmBtn.textContent = 'Mengirim Pengajuan...';
        });
    }
})();
