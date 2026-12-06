import { getCsrfToken, statusBadgeClass } from '/assets/js/app.js';

function initComparisonSlider() {
    const range = document.getElementById('heatmap-slider-range');
    const overlay = document.getElementById('heatmap-compare-overlay');
    const baseImg = document.getElementById('compare-base-img');
    const overlayImg = overlay ? overlay.querySelector('img') : null;
    if (!range || !overlay || !baseImg || !overlayImg) return;

    const syncDimensions = () => {
        const w = baseImg.clientWidth;
        const h = baseImg.clientHeight;
        if (w > 0 && h > 0) {
            overlayImg.style.width = `${w}px`;
            overlayImg.style.height = `${h}px`;
        }
    };

    const setSplit = (pct) => {
        const clamped = Math.min(100, Math.max(0, Number(pct)));
        range.value = String(clamped);
        overlay.style.width = `${clamped}%`;
    };

    if (baseImg.complete) {
        syncDimensions();
    }
    baseImg.addEventListener('load', syncDimensions);
    overlayImg.addEventListener('load', syncDimensions);
    window.addEventListener('resize', syncDimensions);

    range.addEventListener('input', () => {
        setSplit(range.value);
    });

    const presetButtons = document.querySelectorAll('[data-split]');
    for (const btn of presetButtons) {
        btn.addEventListener('click', () => {
            setSplit(btn.getAttribute('data-split') || 50);
        });
    }
}

function renderFallbackTimeline(canvas, labels, values) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    const w = canvas.width = canvas.clientWidth || 720;
    const h = canvas.height = 240;

    ctx.fillStyle = '#09101e';
    ctx.fillRect(0, 0, w, h);
    if (values.length === 0) return;

    const pad = 34;
    ctx.strokeStyle = 'rgba(148, 163, 184, 0.2)';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(pad, pad);
    ctx.lineTo(pad, h - pad);
    ctx.lineTo(w - pad, h - pad);
    ctx.stroke();

    ctx.strokeStyle = '#38bdf8';
    ctx.lineWidth = 2;
    ctx.beginPath();
    values.forEach((val, idx) => {
        const x = pad + (idx / Math.max(1, values.length - 1)) * (w - pad * 2);
        const y = (h - pad) - (Math.min(100, Math.max(0, val)) / 100) * (h - pad * 2);
        if (idx === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    });
    ctx.stroke();

    ctx.fillStyle = '#94a3b8';
    ctx.font = '11px monospace';
    ctx.fillText('100%', 4, pad + 4);
    ctx.fillText('0%', 14, h - pad);
    ctx.fillText(labels[0] || '0s', pad, h - 12);
    ctx.fillText(labels[labels.length - 1] || '', w - pad - 45, h - 12);
}

function initVideoTimelineChart() {
    const canvas = document.getElementById('video-timeline-chart');
    if (!canvas) return;

    const raw = canvas.getAttribute('data-frames');
    if (!raw) return;

    let frames = [];
    try {
        frames = JSON.parse(raw);
    } catch {
        return;
    }

    if (!Array.isArray(frames) || frames.length === 0) return;

    const labels = frames.map((f) => `${Number(f.timestamp_sec).toFixed(2)}s`);
    const values = frames.map((f) => Number(f.fake_probability));

    if (typeof window.Chart === 'function') {
        new window.Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels,
                datasets: [{
                    label: 'Per-Frame Synthetic Probability (%)',
                    data: values,
                    borderColor: '#38bdf8',
                    backgroundColor: 'rgba(56, 189, 248, 0.14)',
                    borderWidth: 2,
                    tension: 0.25,
                    fill: true,
                    pointRadius: 3,
                }],
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        min: 0,
                        max: 100,
                        ticks: { color: '#94a3b8' },
                        grid: { color: 'rgba(148, 163, 184, 0.14)' },
                    },
                    x: {
                        ticks: { color: '#94a3b8' },
                        grid: { color: 'rgba(148, 163, 184, 0.06)' },
                    },
                },
                plugins: {
                    legend: { labels: { color: '#e2e8f0' } },
                },
            },
        });
    } else {
        renderFallbackTimeline(canvas, labels, values);
    }
}

function initReportLiveRefresh() {
    const root = document.getElementById('scan-report-root');
    if (!root) return;

    const status = root.getAttribute('data-job-status');
    const jobUuid = root.getAttribute('data-job-uuid');
    if (!jobUuid || (status !== 'queued' && status !== 'processing')) return;

    const timer = setInterval(async () => {
        try {
            const resp = await fetch(`/scans/${encodeURIComponent(jobUuid)}/status`, {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (!resp.ok) return;
            const data = await resp.json();

            const badge = document.getElementById('report-status-badge');
            if (badge) {
                badge.className = statusBadgeClass(data.status);
                badge.textContent = String(data.status).toUpperCase();
            }

            if (data.status === 'completed' || data.status === 'failed') {
                clearInterval(timer);
                window.location.reload();
            }
        } catch {
            // Retry on next tick
        }
    }, 2000);
}

document.addEventListener('DOMContentLoaded', () => {
    initComparisonSlider();
    initVideoTimelineChart();
    initReportLiveRefresh();
});
