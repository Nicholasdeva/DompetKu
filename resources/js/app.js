const installCard = document.querySelector('[data-pwa-installation]');
const installButton = document.querySelector('[data-pwa-install-button]');
const installStatus = document.querySelector('[data-pwa-install-status]');
const installState = document.querySelector('[data-pwa-install-state]');
const connectionNotice = document.querySelector('[data-connection-notice]');
const standaloneMode = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

let deferredInstallPrompt = null;
let connectionNoticeTimeout = null;

if (document.documentElement.dataset.dompetkuSplash === 'show') {
    window.setTimeout(() => window.dompetkuDismissSplash?.(), 1200);
}

const showConnectionNotice = (message, isOffline) => {
    if (!connectionNotice) {
        return;
    }

    window.clearTimeout(connectionNoticeTimeout);
    connectionNotice.textContent = message;
    connectionNotice.classList.remove('hidden');
    connectionNotice.classList.toggle('border-rose-200', isOffline);
    connectionNotice.classList.toggle('bg-rose-50', isOffline);
    connectionNotice.classList.toggle('text-rose-900', isOffline);
    connectionNotice.classList.toggle('border-emerald-200', !isOffline);
    connectionNotice.classList.toggle('bg-emerald-50', !isOffline);
    connectionNotice.classList.toggle('text-emerald-900', !isOffline);
    connectionNotice.setAttribute('role', isOffline ? 'alert' : 'status');

    if (!isOffline) {
        connectionNoticeTimeout = window.setTimeout(() => connectionNotice.classList.add('hidden'), 5000);
    }
};

window.addEventListener('offline', () => {
    showConnectionNotice('Koneksi terputus. Data keuangan dan perubahan memerlukan koneksi internet.', true);
});

window.addEventListener('online', () => {
    showConnectionNotice('Koneksi kembali. Kamu dapat melanjutkan menggunakan DompetKu.', false);
});

if (!window.navigator.onLine) {
    showConnectionNotice('Koneksi terputus. Data keuangan dan perubahan memerlukan koneksi internet.', true);
}

if (installCard && standaloneMode) {
    installButton?.classList.add('hidden');

    if (installState) {
        installState.textContent = 'DompetKu sedang berjalan sebagai aplikasi yang terpasang.';
    }
}

window.addEventListener('beforeinstallprompt', (event) => {
    if (!installCard || !installButton || standaloneMode) {
        return;
    }

    event.preventDefault();
    deferredInstallPrompt = event;
    installCard.classList.remove('hidden');
    installButton.classList.remove('hidden');
});

installButton?.addEventListener('click', async () => {
    if (!deferredInstallPrompt || !installStatus) {
        return;
    }

    deferredInstallPrompt.prompt();
    const { outcome } = await deferredInstallPrompt.userChoice;
    installStatus.textContent = outcome === 'accepted'
        ? 'Permintaan pemasangan disetujui. Ikuti konfirmasi dari browser untuk menyelesaikannya.'
        : 'Pemasangan belum dilakukan. Kamu dapat mencobanya lagi dari menu browser.';
    installStatus.classList.remove('hidden');
    deferredInstallPrompt = null;
    installButton.classList.add('hidden');
});

window.addEventListener('appinstalled', () => {
    installButton?.classList.add('hidden');

    if (installState) {
        installState.textContent = 'DompetKu berhasil dipasang dan siap dibuka dari layar utama.';
    }
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}

const updateOtpCountdown = () => {
    const countdown = document.querySelector('[data-otp-countdown]');
    const resendButton = document.querySelector('[data-otp-resend]');

    if (!countdown || !resendButton) {
        return;
    }

    const now = Math.floor(Date.now() / 1000);
    const expiresIn = Math.max(0, Number(countdown.dataset.expiresAt) - now);
    const resendIn = Math.max(0, Number(resendButton.dataset.resendAt) - now);
    const minutes = Math.floor(expiresIn / 60);
    const seconds = String(expiresIn % 60).padStart(2, '0');

    countdown.textContent = expiresIn > 0
        ? `Kode berlaku ${minutes}:${seconds} lagi.`
        : 'Kode kedaluwarsa. Kirim kode baru untuk melanjutkan.';
    resendButton.disabled = resendIn > 0;
    resendButton.textContent = resendIn > 0
        ? `${resendButton.dataset.label} (${resendIn} detik)`
        : resendButton.dataset.label;
};

updateOtpCountdown();
window.setInterval(updateOtpCountdown, 1000);
