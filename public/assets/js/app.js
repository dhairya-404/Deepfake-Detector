/**
 * Deepfake Shield — Shared Frontend Security & Utility Module (CSP-safe)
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
