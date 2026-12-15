// Module1/js/student_documents.js
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarEl = document.getElementById('userAvatar');
    const userDropdown = document.getElementById('userDropdown');
    const logoutBtn    = document.getElementById('logoutBtn');
    const alertBanner  = document.getElementById('alertBanner');

    // 1. Global Click Handler for Top-Right Avatar Dropdown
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
    });

    // 2. Logout Handler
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

    // Resolve uploaded file paths safely from Module1/
    function resolveDocUrl(filePath) {
        if (!filePath) return '#';
        if (/^(https?:\/\/|\/|\.\.\/)/i.test(filePath)) return filePath;
        return `../${filePath}`;
    }

    function getStatusClass(status) {
        const s = (status || '').toLowerCase();
        if (s === 'approved' || s === 'verified') return 'verified';
        if (s === 'rejected') return 'rejected';
        return 'pending';
    }

    // Show selected file name inside the dashed dropzone
    document.querySelectorAll('.file-drop-label input[type="file"]').forEach(input => {
        input.addEventListener('change', () => {
            const labelSpan = input.parentElement.querySelector('.file-label-text');
            if (input.files && input.files.length > 0) {
                labelSpan.textContent = input.files[0].name;
            } else {
                labelSpan.textContent = 'Choose PDF, JPG, or PNG file...';
            }
        });
    });

    function renderDocuments(data) {
        const { user, documents } = data;

        // Topbar user info
        document.getElementById('topUserName').textContent = user.name;
        document.getElementById('topUserRole').textContent = user.matric_number
            ? `Student • ${user.matric_number}`
            : 'Student';
        userAvatarEl.textContent = getInitials(user.name);

        // Account status pill
        const accBadge = document.getElementById('accountStatusBadge');
        accBadge.textContent = user.status;
        accBadge.className = `status-pill ${getStatusClass(user.status)}`;

        // Map documents by type
        const idDoc     = documents.find(d => d.document_type === 'Student ID');
        const enrollDoc = documents.find(d => d.document_type === 'Course Enrollment');

        updateDocCard(idDoc, 'statusStudentId', 'boxStudentId', 'Replace Student ID');
        updateDocCard(enrollDoc, 'statusEnrollment', 'boxEnrollment', 'Replace Enrollment Slip');

        // Render history table
        const tbody = document.getElementById('documentsTableBody');
        if (!documents.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="empty-cell">No verification documents uploaded yet.</td></tr>';
            return;
        }

        tbody.innerHTML = documents.map(doc => `
            <tr>
                <td><strong>${escapeHtml(doc.document_type)}</strong></td>
                <td>${escapeHtml(doc.original_name)}</td>
                <td>${escapeHtml(doc.uploaded_at)}</td>
                <td><span class="status-pill ${getStatusClass(doc.review_status)}">${escapeHtml(doc.review_status)}</span></td>
                <td><a href="${escapeHtml(resolveDocUrl(doc.file_path))}" target="_blank" class="btn-view-file">View file</a></td>
            </tr>
        `).join('');
    }

    function updateDocCard(doc, statusId, boxId, replaceBtnLabel) {
        const statusEl = document.getElementById(statusId);
        const boxEl    = document.getElementById(boxId);
        const cardEl   = boxEl.closest('.doc-card');
        const btnEl    = cardEl.querySelector('button[type="submit"]');

        if (!doc) {
            statusEl.textContent = 'Not uploaded';
            statusEl.className   = 'status-pill';
            boxEl.innerHTML      = '<span class="no-file-text">No document uploaded yet.</span>';
            return;
        }

        statusEl.textContent = doc.review_status;
        statusEl.className   = `status-pill ${getStatusClass(doc.review_status)}`;
        btnEl.textContent    = replaceBtnLabel;

        boxEl.innerHTML = `
            <div class="uploaded-file-row">
                <div class="uploaded-file-meta">
                    <strong>${escapeHtml(doc.original_name)}</strong>
                    <span>Uploaded: ${escapeHtml(doc.uploaded_at)}</span>
                </div>
                <a href="${escapeHtml(resolveDocUrl(doc.file_path))}" target="_blank" class="btn-view-file">Preview</a>
            </div>
        `;
    }

    function loadDocuments() {
        fetch('student_documents.php?ajax=1', {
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
                renderDocuments(data);
            })
            .catch(() => showAlert('Error connecting to server.', 'error'));
    }

    // Handle Upload Form Submissions
    document.querySelectorAll('.upload-form').forEach(form => {
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            const docType   = form.dataset.docType;
            const fileInput = form.querySelector('input[type="file"]');
            const submitBtn = form.querySelector('button[type="submit"]');

            if (!fileInput.files || !fileInput.files.length) {
                showAlert('Please choose a PDF, JPG, or PNG file first.', 'error');
                return;
            }

            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Uploading...';

            const formData = new FormData();
            formData.append('document_type', docType);
            formData.append('document_file', fileInput.files[0]);

            fetch('student_documents.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
                .then(res => res.json())
                .then(data => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;

                    if (data.status === 'success') {
                        form.reset();
                        form.querySelector('.file-label-text').textContent = 'Choose PDF, JPG, or PNG file...';
                        showAlert(data.message || 'Document uploaded successfully.', 'success');
                        renderDocuments(data);
                    } else {
                        showAlert(data.message || 'Failed to upload document.', 'error');
                    }
                })
                .catch(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                    showAlert('Server error while uploading document.', 'error');
                });
        });
    });

    loadDocuments();
});