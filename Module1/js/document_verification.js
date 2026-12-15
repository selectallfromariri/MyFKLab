// Module1/js/document_verification.js
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarEl = document.getElementById('userAvatar');
    const userDropdown = document.getElementById('userDropdown');
    const logoutBtn    = document.getElementById('logoutBtn');
    const alertBanner  = document.getElementById('alertBanner');
    const docsTbody    = document.getElementById('documentsTableBody');
    const searchInput  = document.getElementById('searchInput');
    const typeFilter   = document.getElementById('typeFilterSelect');

    let allDocuments = [];
    let statusFilter = 'All';
    let currentDocId = null;

    // Pre-fill search if navigated from User Management (?search=...)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('search')) {
        searchInput.value = urlParams.get('search');
    }

    // Global Click Handler (Dropdown & Modal Close)
    document.addEventListener('click', (e) => {
        const clickedAvatar = e.target.closest('#userAvatar');
        if (clickedAvatar && userDropdown) {
            e.stopPropagation();
            const isOpen = userDropdown.classList.toggle('show');
            clickedAvatar.setAttribute('aria-expanded', String(isOpen));
            return;
        }

        if (userDropdown && !userDropdown.contains(e.target)) {
            userDropdown.classList.remove('show');
            if (userAvatarEl) userAvatarEl.setAttribute('aria-expanded', 'false');
        }

        const closeTarget = e.target.closest('[data-close-modal]');
        if (closeTarget) {
            const modal = document.getElementById(closeTarget.dataset.closeModal);
            if (modal) modal.classList.remove('show');
        }

        if (e.target.classList.contains('modal-backdrop')) {
            e.target.classList.remove('show');
        }
    });

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            if (!confirm('Are you sure you want to log out of MyFKLab?')) return;
            fetch('logout.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(res => res.json())
                .then(data => { window.location.href = data.redirect || 'login.php'; })
                .catch(() => { window.location.href = 'logout.php'; });
        });
    }

    function showAlert(message, type = 'success') {
        alertBanner.textContent = message;
        alertBanner.className = `alert-banner ${type}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function resolveDocUrl(filePath) {
        if (!filePath) return '#';
        if (/^(https?:\/\/|\/|\.\.\/)/i.test(filePath)) return filePath;
        return `../${filePath}`;
    }

    function getStatusClass(status) {
        const s = (status || '').toLowerCase();
        if (s === 'approved') return 'approved';
        if (s === 'rejected') return 'rejected';
        return 'pending';
    }

    function updateStats() {
        const total    = allDocuments.length;
        const pending  = allDocuments.filter(d => d.review_status === 'Pending').length;
        const approved = allDocuments.filter(d => d.review_status === 'Approved').length;
        const rejected = allDocuments.filter(d => d.review_status === 'Rejected').length;

        document.getElementById('statTotalDocs').textContent    = total;
        document.getElementById('statPendingDocs').textContent  = pending;
        document.getElementById('statApprovedDocs').textContent = approved;
        document.getElementById('statRejectedDocs').textContent = rejected;

        const badge = document.getElementById('sidebarPendingDocsBadge');
        if (pending > 0) {
            badge.textContent = pending;
            badge.style.display = 'inline-flex';
        } else {
            badge.style.display = 'none';
        }
    }

    function renderDocumentsTable() {
        const query   = searchInput.value.trim().toLowerCase();
        const typeVal = typeFilter.value;

        const filtered = allDocuments.filter(d => {
            const matchStatus = (statusFilter === 'All') || (d.review_status === statusFilter);
            const matchType   = (typeVal === 'All') || (d.document_type === typeVal);
            const matchQuery  = !query ||
                (d.student_name || '').toLowerCase().includes(query) ||
                (d.student_email || '').toLowerCase().includes(query) ||
                (d.matric_number || '').toLowerCase().includes(query) ||
                (d.original_name || '').toLowerCase().includes(query);
            return matchStatus && matchType && matchQuery;
        });

        if (!filtered.length) {
            docsTbody.innerHTML = '<tr><td colspan="7" class="empty-cell">No verification documents match the current filters.</td></tr>';
            return;
        }

        docsTbody.innerHTML = filtered.map(d => {
            const fileUrl = escapeHtml(resolveDocUrl(d.file_path));

            return `
                <tr>
                    <td>
                        <span class="user-cell-name">${escapeHtml(d.student_name)}</span>
                        <span class="user-cell-email">${escapeHtml(d.student_email)}</span>
                    </td>
                    <td>${escapeHtml(d.matric_number || '—')}</td>
                    <td><strong>${escapeHtml(d.document_type)}</strong></td>
                    <td>
                        <span class="user-cell-name">${escapeHtml(d.original_name)}</span>
                        <span class="user-cell-email">Uploaded: ${escapeHtml(d.uploaded_at)}</span>
                    </td>
                    <td><span class="status-pill ${getStatusClass(d.account_status)}">${escapeHtml(d.account_status)}</span></td>
                    <td><span class="status-pill ${getStatusClass(d.review_status)}">${escapeHtml(d.review_status)}</span></td>
                    <td>
                        <div class="table-actions">
                            <a href="${fileUrl}" target="_blank" class="btn-xs btn-xs-gray">View file</a>
                            <button type="button" class="btn-xs ${d.review_status === 'Pending' ? 'btn-xs-gold' : 'btn-xs-teal'}" data-action="review" data-id="${d.document_id}">
                                ${d.review_status === 'Pending' ? 'Verify' : 'Details'}
                            </button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function loadDocumentsData() {
        fetch('document_verification.php?ajax=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'unauthenticated') {
                    window.location.href = data.redirect;
                    return;
                }
                if (data.status === 'forbidden') {
                    window.location.href = data.redirect || 'dashboard.php';
                    return;
                }
                if (data.status !== 'success') {
                    showAlert(data.message || 'Unable to load documents.', 'error');
                    return;
                }

                allDocuments = data.documents || [];

                document.getElementById('topUserName').textContent = data.admin.name;
                document.getElementById('topUserRole').textContent = data.admin.role_name;
                userAvatarEl.textContent = getInitials(data.admin.name);

                const usersBadge = document.getElementById('sidebarPendingUsersBadge');
                if (usersBadge && data.pending_users > 0) {
                    usersBadge.textContent = data.pending_users;
                    usersBadge.style.display = 'inline-flex';
                }

                updateStats();
                renderDocumentsTable();
            })
            .catch(() => showAlert('Error connecting to server.', 'error'));
    }

    // Filter Tabs & Search
    document.querySelectorAll('.filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            statusFilter = tab.dataset.filter;
            renderDocumentsTable();
        });
    });

    searchInput.addEventListener('input', renderDocumentsTable);
    typeFilter.addEventListener('change', renderDocumentsTable);

    // Table Action Delegation
    docsTbody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action="review"]');
        if (!btn) return;

        const docId = Number(btn.dataset.id);
        const doc   = allDocuments.find(d => Number(d.document_id) === docId);
        if (doc) openDocReviewModal(doc);
    });

    function openDocReviewModal(doc) {
        currentDocId = doc.document_id;

        document.getElementById('docReviewDetails').innerHTML = `
            <div class="review-field"><span>Student name</span><strong>${escapeHtml(doc.student_name)}</strong></div>
            <div class="review-field"><span>Matric number</span><strong>${escapeHtml(doc.matric_number || '—')}</strong></div>
            <div class="review-field"><span>Document type</span><strong>${escapeHtml(doc.document_type)}</strong></div>
            <div class="review-field"><span>File name</span><strong>${escapeHtml(doc.original_name)}</strong></div>
            <div class="review-field"><span>Uploaded at</span><strong>${escapeHtml(doc.uploaded_at)}</strong></div>
            <div class="review-field"><span>Current document status</span><strong>${escapeHtml(doc.review_status)}</strong></div>
            <div class="review-field"><span>Academic program</span><strong>${escapeHtml(doc.program_name || '—')}</strong></div>
            <div class="review-field"><span>Account registration status</span><strong>${escapeHtml(doc.account_status)}</strong></div>
        `;

        document.getElementById('modalPreviewFileLink').href = resolveDocUrl(doc.file_path);
        document.getElementById('docReviewModal').classList.add('show');
    }

    function submitDocumentDecision(decision) {
        if (!currentDocId) return;

        fetch('document_verification.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'review_document',
                document_id: currentDocId,
                decision: decision
            })
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    document.getElementById('docReviewModal').classList.remove('show');
                    allDocuments = data.documents || allDocuments;
                    updateStats();
                    renderDocumentsTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Failed to update document status.', 'error');
                }
            })
            .catch(() => showAlert('Server error while verifying document.', 'error'));
    }

    document.getElementById('btnApproveDoc').addEventListener('click', () => submitDocumentDecision('Approved'));
    document.getElementById('btnRejectDoc').addEventListener('click', () => {
        if (confirm('Reject this verification document? The student will need to upload a valid replacement.')) {
            submitDocumentDecision('Rejected');
        }
    });

    loadDocumentsData();
});