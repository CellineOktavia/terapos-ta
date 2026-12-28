(function () {
    'use strict';

    const toneIcons = {
        info: 'bi-info-circle-fill',
        confirm: 'bi-question-circle-fill',
        success: 'bi-check-circle-fill',
        warning: 'bi-exclamation-triangle-fill',
        danger: 'bi-exclamation-octagon-fill',
        error: 'bi-exclamation-octagon-fill',
    };

    const toneButtons = {
        info: 'btn-primary',
        confirm: 'btn-primary',
        success: 'btn-success',
        warning: 'btn-warning',
        danger: 'btn-danger',
        error: 'btn-danger',
    };

    let activeConfirmation = null;
    let activeModal = null;
    let returnFocus = null;

    function showConfirmation(options) {
        if (activeConfirmation) {
            activeConfirmation(false);
        }

        const modalElement = document.getElementById('teraposConfirmModal');
        const title = document.getElementById('teraposConfirmTitle');
        const message = document.getElementById('teraposConfirmMessage');
        const icon = document.getElementById('teraposConfirmIcon');
        const details = document.getElementById('teraposConfirmDetails');
        const accept = document.getElementById('teraposConfirmAccept');
        const cancel = document.getElementById('teraposConfirmCancel');
        const tone = toneIcons[options.tone] ? options.tone : 'confirm';

        title.textContent = options.title || 'Konfirmasi';
        message.textContent = options.message || '';
        icon.className = 'terapos-modal-icon ' + tone;
        icon.innerHTML = '';
        const iconElement = document.createElement('i');
        iconElement.className = 'bi ' + toneIcons[tone];
        icon.appendChild(iconElement);
        details.replaceChildren();

        if (Array.isArray(options.details) && options.details.length) {
            options.details.forEach(function (item) {
                const line = document.createElement('div');
                line.className = 'small' + (item.emphasis ? ' fw-bold' : '');
                line.textContent = item.label ? item.label + ': ' + item.value : item.value;
                details.appendChild(line);
            });
            details.classList.remove('d-none');
        } else {
            details.classList.add('d-none');
        }

        accept.textContent = options.confirmText || 'Konfirmasi';
        accept.className = 'btn ' + (toneButtons[tone] || toneButtons.confirm) +
            ' px-4 py-2 rounded-3 fw-semibold';
        accept.disabled = false;
        returnFocus = document.activeElement;

        return new Promise(function (resolve) {
            let settled = false;
            function finish(result) {
                if (settled) return;
                settled = true;
                activeConfirmation = null;
                accept.removeEventListener('click', onAccept);
                modalElement.removeEventListener('hidden.bs.modal', onHidden);
                resolve(result);
            }
            function onAccept() {
                accept.disabled = true;
                finish(true);
                activeModal.hide();
            }
            function onHidden() {
                finish(false);
                if (returnFocus && returnFocus.isConnected) returnFocus.focus();
            }
            function onShown() {
                cancel.focus();
            }

            activeConfirmation = finish;
            accept.addEventListener('click', onAccept);
            modalElement.addEventListener('hidden.bs.modal', onHidden);
            modalElement.addEventListener('shown.bs.modal', onShown, { once: true });
            activeModal = bootstrap.Modal.getOrCreateInstance(modalElement, {
                backdrop: true,
                keyboard: true,
                focus: true,
            });
            activeModal.show();
        });
    }

    function notify(message, tone) {
        const stack = document.getElementById('teraposToastStack');
        const normalizedTone = toneIcons[tone] ? tone : 'info';
        const toast = document.createElement('div');
        toast.className = 'terapos-toast ' + normalizedTone;
        toast.setAttribute('role', normalizedTone === 'danger' || normalizedTone === 'error' ? 'alert' : 'status');
        const icon = document.createElement('i');
        icon.className = 'bi ' + toneIcons[normalizedTone];
        icon.setAttribute('aria-hidden', 'true');
        const text = document.createElement('div');
        text.className = 'small';
        text.textContent = message;
        toast.append(icon, text);
        stack.appendChild(toast);
        window.setTimeout(function () {
            toast.remove();
        }, 5000);
    }

    function priceConfirmation(form) {
        if (!form.hasAttribute('data-terapos-price-confirm')) return null;

        const priceInput = form.querySelector('[name="harga_jual"]');
        if (!priceInput || !window.TeraposCurrency) return null;

        const originalPrice = Number(form.dataset.originalPrice || 0);
        const newPrice = TeraposCurrency.number(priceInput.value);
        if (newPrice === originalPrice) return null;

        const newCode = newPrice
            ? form.dataset.codeBase + '-' + (newPrice / 1000).toFixed(3).replace(/\.?0+$/, '')
            : form.dataset.oldCode;

        return {
            title: 'Simpan Perubahan Barang?',
            message: 'Perubahan harga jual akan memperbarui kode barang secara otomatis.',
            tone: 'warning',
            confirmText: 'Simpan Perubahan',
            details: [
                { label: 'Harga jual lama', value: 'Rp ' + originalPrice.toLocaleString('id-ID') },
                { label: 'Harga jual baru', value: 'Rp ' + newPrice.toLocaleString('id-ID') },
                { label: 'Kode lama', value: form.dataset.oldCode },
                { label: 'Kode baru', value: newCode },
                { label: 'Informasi', value: 'ID barang, stok, dan riwayat transaksi tetap dipertahankan.' },
            ],
        };
    }

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.dataset.teraposConfirmed === 'true') {
            delete form.dataset.teraposConfirmed;
            return;
        }

        const confirmation = priceConfirmation(form) || (
            form.hasAttribute('data-terapos-confirm-title')
                ? {
                    title: form.dataset.teraposConfirmTitle,
                    message: form.dataset.teraposConfirmMessage,
                    tone: form.dataset.teraposConfirmTone || 'confirm',
                    confirmText: form.dataset.teraposConfirmText || 'Konfirmasi',
                    details: form.dataset.teraposConfirmDetail
                        ? [{ label: '', value: form.dataset.teraposConfirmDetail }]
                        : [],
                }
                : null
        );

        if (confirmation) {
            event.preventDefault();
            event.stopImmediatePropagation();
            const submitter = event.submitter;
            showConfirmation(confirmation).then(function (confirmed) {
                if (!confirmed) return;
                form.dataset.teraposConfirmed = 'true';
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter || undefined);
                } else {
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
            return;
        }

    }, true);

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.dataset.teraposSubmitting === 'true') {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        form.dataset.teraposSubmitting = 'true';
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
            button.disabled = true;
        });
    });

    window.TeraposUI = {
        confirm: showConfirmation,
        notify: notify,
    };

    document.querySelectorAll('[data-terapos-flash]').forEach(function (flash) {
        const message = flash.dataset.message || '';
        const alreadyVisible = Array.from(document.querySelectorAll('.alert'))
            .some(function (alert) {
                return alert.textContent.includes(message);
            });
        if (message && !alreadyVisible) {
            notify(message, flash.dataset.tone || 'info');
        }
    });
}());
