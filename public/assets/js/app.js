/**
 * Deepfake Shield — Shared Frontend Security, Navigation & Utility Module (CSP-safe)
 */
export function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

export function verdictBadgeClass(verdict) {
    switch (verdict) {
        case 'REAL':
            return 'dfs-badge dfs-badge-real';
        case 'SUSPICIOUS':
            return 'dfs-badge dfs-badge-suspicious';
        case 'FAKE':
            return 'dfs-badge dfs-badge-fake';
        default:
            return 'dfs-badge dfs-badge-neutral';
    }
}

export function statusBadgeClass(status) {
    switch (status) {
        case 'completed':
            return 'dfs-badge dfs-badge-real';
        case 'processing':
            return 'dfs-badge dfs-badge-info';
        case 'failed':
            return 'dfs-badge dfs-badge-fake';
        default:
            return 'dfs-badge dfs-badge-neutral';
    }
}

function initSidebarToggle() {
    const toggleBtn = document.getElementById('sidebar-toggle-btn');
    const sidebar = document.getElementById('dfs-sidebar');
    if (!toggleBtn || !sidebar) return;

    toggleBtn.addEventListener('click', () => {
        sidebar.classList.toggle('is-open');
    });

    document.addEventListener('click', (e) => {
        if (!sidebar.classList.contains('is-open')) return;
        const target = e.target;
        if (target instanceof Node && !sidebar.contains(target) && !toggleBtn.contains(target)) {
            sidebar.classList.remove('is-open');
        }
    });
}

function initPasswordToggles() {
    const buttons = document.querySelectorAll('[data-toggle-password]');
    for (const btn of buttons) {
        const targetId = btn.getAttribute('data-toggle-password');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) continue;

        btn.addEventListener('click', () => {
            const isHidden = input.getAttribute('type') === 'password';
            input.setAttribute('type', isHidden ? 'text' : 'password');
            btn.textContent = isHidden ? 'Hide' : 'Show';
        });
    }
}

function initCopyButtons() {
    const buttons = document.querySelectorAll('[data-copy-text]');
    for (const btn of buttons) {
        btn.addEventListener('click', async () => {
            const text = btn.getAttribute('data-copy-text') || '';
            if (!text) return;
            try {
                await navigator.clipboard.writeText(text);
                const orig = btn.textContent;
                btn.textContent = 'Copied';
                setTimeout(() => {
                    btn.textContent = orig;
                }, 1500);
            } catch {
                // Clipboard unavailable in insecure context
            }
        });
    }
}

function initScoreMeters() {
    const meters = document.querySelectorAll('[data-score-width]');
    for (const el of meters) {
        const val = Number(el.getAttribute('data-score-width'));
        if (!Number.isNaN(val)) {
            el.style.width = `${Math.min(100, Math.max(0, val))}%`;
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initSidebarToggle();
    initPasswordToggles();
    initCopyButtons();
    initScoreMeters();
});
