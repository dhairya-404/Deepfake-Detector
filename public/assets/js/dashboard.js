import { getCsrfToken, statusBadgeClass, verdictBadgeClass } from '/assets/js/app.js';

const ALLOWED_MIME_LIMITS = {
    'image/jpeg': 15 * 1024 * 1024,
    'image/png': 15 * 1024 * 1024,
    'image/webp': 15 * 1024 * 1024,
    'video/mp4': 150 * 1024 * 1024,
    'video/webm': 150 * 1024 * 1024,
    'video/quicktime': 150 * 1024 * 1024,
    'audio/wav': 25 * 1024 * 1024,
    'audio/x-wav': 25 * 1024 * 1024,
    'audio/mpeg': 25 * 1024 * 1024,
    'audio/ogg': 25 * 1024 * 1024,
};

function setFeedback(message, isError = false) {
    const box = document.getElementById('upload-feedback');
    if (!box) return;
    box.textContent = message;
    box.className = isError ? 'dfs-alert dfs-alert-error' : 'dfs-alert dfs-alert-info';
}

function setProgress(percent) {
    const wrap = document.getElementById('upload-progress-wrap');
    const bar = document.getElementById('upload-progress-bar');
    if (wrap) wrap.classList.remove('dfs-hidden');
    if (bar) bar.style.width = `${Math.min(100, Math.max(0, percent))}%`;
}

function appendActiveJobRow(data, originalName) {
    const tbody = document.getElementById('jobs-table-body');
    if (!tbody) return;

    const emptyRow = document.getElementById('jobs-empty-row');
    if (emptyRow) emptyRow.remove();

    const tr = document.createElement('tr');
    tr.setAttribute('data-job-uuid', data.job_uuid);
    tr.setAttribute('data-job-status', 'queued');

    const cells = [
        { text: data.job_uuid.slice(0, 8) + '...', cls: 'dfs-mono' },
        { text: originalName },
        { text: data.media_type.toUpperCase() },
        { badge: 'QUEUED', badgeCls: statusBadgeClass('queued'), role: 'status' },
        { badge: 'PENDING', badgeCls: verdictBadgeClass(null), role: 'verdict' },
        { text: '—', role: 'confidence' },
        { text: data.file_hash_sha256.slice(0, 12) + '...', cls: 'dfs-mono' },
    ];

    for (const cfg of cells) {
        const td = document.createElement('td');
        if (cfg.cls) td.className = cfg.cls;
        if (cfg.role) td.setAttribute('data-col', cfg.role);
        if (cfg.badge) {
            const span = document.createElement('span');
            span.className = cfg.badgeCls;
            span.textContent = cfg.badge;
            td.appendChild(span);
        } else {
            td.textContent = cfg.text;
        }
        tr.appendChild(td);
    }

    const actionTd = document.createElement('td');
    const link = document.createElement('a');
    link.href = `/scans/${encodeURIComponent(data.job_uuid)}`;
    link.className = 'dfs-btn-outline';
    link.textContent = 'Inspect';
    actionTd.appendChild(link);
    tr.appendChild(actionTd);

    tbody.prepend(tr);
}

function uploadMediaFile(file) {
    if (!file) return;
    const maxBytes = ALLOWED_MIME_LIMITS[file.type];
    if (file.type && !maxBytes) {
        setFeedback(`Unsupported MIME type (${file.type}). Allowed: JPEG, PNG, WEBP, MP4, WEBM, MOV, WAV, MP3, OGG.`, true);
        return;
    }
    if (maxBytes && file.size > maxBytes) {
        setFeedback(`File exceeds maximum permitted limit (${Math.round(maxBytes / (1024 * 1024))} MB).`, true);
        return;
    }

    const formData = new FormData();
    formData.append('media', file);

    const xhr = new XMLHttpRequest();
    xhr.open('POST', '/scans/upload', true);
    xhr.setRequestHeader('X-CSRF-TOKEN', getCsrfToken());
    xhr.setRequestHeader('Accept', 'application/json');

    xhr.upload.addEventListener('progress', (evt) => {
        if (evt.lengthComputable) {
            setProgress((evt.loaded / evt.total) * 100);
        }
    });

    xhr.addEventListener('load', () => {
        try {
            const payload = JSON.parse(xhr.responseText);
            if (xhr.status >= 200 && xhr.status < 300) {
                setProgress(100);
                setFeedback(`Ingested & queued (${payload.job_uuid}). SHA-256: ${payload.file_hash_sha256}`);
                appendActiveJobRow(payload, file.name);
            } else {
                setFeedback(payload.error || `Upload rejected (HTTP ${xhr.status}).`, true);
            }
        } catch {
            setFeedback(`Unexpected server response (HTTP ${xhr.status}).`, true);
        }
    });

    xhr.addEventListener('error', () => {
        setFeedback('Network error while uploading media artifact.', true);
    });

    setFeedback(`Uploading ${file.name}...`);
    setProgress(5);
    xhr.send(formData);
}

function initUploader() {
    const zone = document.getElementById('forensic-dropzone');
    const fileInput = document.getElementById('media-file-input');
    if (!zone || !fileInput) return;

    // Enhance with Dropzone.js if vendored; otherwise native drag-and-drop XHR handles everything seamlessly.
    if (typeof window.Dropzone === 'function') {
        window.Dropzone.autoDiscover = false;
    }

    zone.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files[0]) {
            uploadMediaFile(fileInput.files[0]);
            fileInput.value = '';
        }
    });

    zone.addEventListener('dragover', (e) => {
        e.preventDefault();
        zone.classList.add('is-dragover');
    });

    zone.addEventListener('dragleave', () => {
        zone.classList.remove('is-dragover');
    });

    zone.addEventListener('drop', (e) => {
        e.preventDefault();
        zone.classList.remove('is-dragover');
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
            uploadMediaFile(e.dataTransfer.files[0]);
        }
    });
}

async function pollActiveJobs() {
    const activeRows = document.querySelectorAll('tr[data-job-uuid][data-job-status="queued"], tr[data-job-uuid][data-job-status="processing"]');
    if (activeRows.length === 0) return;

    for (const row of activeRows) {
        const uuid = row.getAttribute('data-job-uuid');
        if (!uuid) continue;

        try {
            const resp = await fetch(`/scans/${encodeURIComponent(uuid)}/status`, {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });
            if (!resp.ok) continue;
            const data = await resp.json();

            row.setAttribute('data-job-status', data.status);

            const statusCell = row.querySelector('[data-col="status"] span');
            if (statusCell) {
                statusCell.className = statusBadgeClass(data.status);
                statusCell.textContent = String(data.status).toUpperCase();
            }

            const verdictCell = row.querySelector('[data-col="verdict"] span');
            if (verdictCell && data.verdict) {
                verdictCell.className = verdictBadgeClass(data.verdict);
                verdictCell.textContent = data.verdict;
            }

            const confCell = row.querySelector('[data-col="confidence"]');
            if (confCell && data.confidence_score !== null) {
                confCell.textContent = `${Number(data.confidence_score).toFixed(2)}%`;
            }
        } catch {
            // Silent retry on next 2-second poll tick
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initUploader();
    setInterval(pollActiveJobs, 2000);
});
