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

let activeFilter = 'all';
let searchTerm = '';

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

function formatUtcElapsed(utcString, serverEpoch) {
    if (!utcString) return '';
    const parsed = Date.parse(utcString.replace(' ', 'T') + 'Z');
    if (Number.isNaN(parsed)) return '';
    const nowMs = serverEpoch ? serverEpoch * 1000 : Date.now();
    const secs = Math.max(0, Math.round((nowMs - parsed) / 1000));
    if (secs < 60) return `${secs}s`;
    const mins = Math.floor(secs / 60);
    return `${mins}m ${secs % 60}s`;
}

function renderStatusBadge(cell, status, elapsedLabel = '') {
    cell.textContent = '';
    const span = document.createElement('span');
    span.className = statusBadgeClass(status);
    if (status === 'queued' || status === 'processing') {
        const dot = document.createElement('span');
        dot.className = 'dfs-pulse-dot';
        span.appendChild(dot);
    }
    const label = elapsedLabel ? `${String(status).toUpperCase()} (${elapsedLabel})` : String(status).toUpperCase();
    span.appendChild(document.createTextNode(label));
    cell.appendChild(span);
}

function applyTableFilters() {
    const rows = document.querySelectorAll('#jobs-table-body tr[data-job-uuid]');
    for (const row of rows) {
        const status = row.getAttribute('data-job-status') || '';
        const verdict = row.getAttribute('data-job-verdict') || '';
        const haystack = (row.getAttribute('data-job-search') || row.textContent || '').toLowerCase();

        let filterPass = true;
        if (activeFilter === 'active') {
            filterPass = status === 'queued' || status === 'processing';
        } else if (activeFilter !== 'all') {
            filterPass = verdict === activeFilter;
        }

        const searchPass = !searchTerm || haystack.includes(searchTerm);
        row.classList.toggle('dfs-hidden', !(filterPass && searchPass));
    }
}

function appendActiveJobRow(data, originalName) {
    const tbody = document.getElementById('jobs-table-body');
    if (!tbody) return;

    const emptyRow = document.getElementById('jobs-empty-row');
    if (emptyRow) emptyRow.remove();

    const tr = document.createElement('tr');
    tr.setAttribute('data-job-uuid', data.job_uuid);
    tr.setAttribute('data-job-status', 'queued');
    tr.setAttribute('data-job-verdict', 'PENDING');
    tr.setAttribute('data-job-search', `${data.job_uuid} ${originalName}`.toLowerCase());

    const tdUuid = document.createElement('td');
    tdUuid.className = 'dfs-mono';
    tdUuid.textContent = data.job_uuid.slice(0, 8) + '...';
    tr.appendChild(tdUuid);

    const tdName = document.createElement('td');
    tdName.textContent = originalName;
    tr.appendChild(tdName);

    const tdType = document.createElement('td');
    tdType.textContent = data.media_type.toUpperCase();
    tr.appendChild(tdType);

    const tdStatus = document.createElement('td');
    tdStatus.setAttribute('data-col', 'status');
    renderStatusBadge(tdStatus, 'queued', '0s');
    tr.appendChild(tdStatus);

    const tdVerdict = document.createElement('td');
    tdVerdict.setAttribute('data-col', 'verdict');
    const vSpan = document.createElement('span');
    vSpan.className = verdictBadgeClass(null);
    vSpan.textContent = 'PENDING';
    tdVerdict.appendChild(vSpan);
    tr.appendChild(tdVerdict);

    const tdConf = document.createElement('td');
    tdConf.setAttribute('data-col', 'confidence');
    tdConf.className = 'dfs-tabular';
    tdConf.textContent = '—';
    tr.appendChild(tdConf);

    const tdHash = document.createElement('td');
    tdHash.className = 'dfs-mono';
    tdHash.textContent = data.file_hash_sha256.slice(0, 12) + '...';
    tr.appendChild(tdHash);

    const actionTd = document.createElement('td');
    const link = document.createElement('a');
    link.href = `/scans/${encodeURIComponent(data.job_uuid)}`;
    link.className = 'dfs-btn dfs-btn-outline dfs-btn-sm';
    link.textContent = 'Inspect';
    actionTd.appendChild(link);
    tr.appendChild(actionTd);

    tbody.prepend(tr);
    applyTableFilters();
    updateQueueNotice();
}

function updateQueueNotice() {
    const banner = document.getElementById('queue-worker-notice');
    if (!banner) return;
    const activeCount = document.querySelectorAll('tr[data-job-uuid][data-job-status="queued"], tr[data-job-uuid][data-job-status="processing"]').length;
    banner.classList.toggle('dfs-hidden', activeCount === 0);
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
                setFeedback(`Ingested & queued (${payload.job_uuid.slice(0, 8)}...). SHA-256: ${payload.file_hash_sha256}`);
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

    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
    setFeedback(`Uploading ${file.name} (${sizeMb} MB)...`);
    setProgress(5);
    xhr.send(formData);
}

function initUploader() {
    const zone = document.getElementById('forensic-dropzone');
    const fileInput = document.getElementById('media-file-input');
    if (!zone || !fileInput) return;

    if (typeof window.Dropzone === 'function') {
        window.Dropzone.autoDiscover = false;
    }

    zone.addEventListener('click', () => fileInput.click());
    zone.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            fileInput.click();
        }
    });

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

function initFilters() {
    const filterButtons = document.querySelectorAll('[data-filter-status]');
    for (const btn of filterButtons) {
        btn.addEventListener('click', () => {
            activeFilter = btn.getAttribute('data-filter-status') || 'all';
            for (const b of filterButtons) {
                b.classList.toggle('is-selected', b === btn);
            }
            applyTableFilters();
        });
    }

    const searchInput = document.getElementById('jobs-search-input');
    if (searchInput) {
        searchInput.addEventListener('input', () => {
            searchTerm = searchInput.value.trim().toLowerCase();
            applyTableFilters();
        });
    }
}

async function pollActiveJobs() {
    const activeRows = document.querySelectorAll('tr[data-job-uuid][data-job-status="queued"], tr[data-job-uuid][data-job-status="processing"]');
    updateQueueNotice();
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
            if (data.verdict) {
                row.setAttribute('data-job-verdict', data.verdict);
            }

            const statusCell = row.querySelector('[data-col="status"]');
            if (statusCell) {
                const refTime = data.status === 'processing' ? data.started_at : data.created_at;
                const elapsed = (data.status === 'queued' || data.status === 'processing')
                    ? formatUtcElapsed(refTime, data.server_utc_epoch)
                    : '';
                renderStatusBadge(statusCell, data.status, elapsed);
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

    updateQueueNotice();
    applyTableFilters();
}

document.addEventListener('DOMContentLoaded', () => {
    initUploader();
    initFilters();
    updateQueueNotice();
    setInterval(pollActiveJobs, 2000);
});
