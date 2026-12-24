// Penalty Details & QR Receipt Connected to penaltydetails.php
document.addEventListener('DOMContentLoaded', () => {
    const { applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    const params = new URLSearchParams(window.location.search);
    const idParam = params.get('id');
    const qrParam = params.get('qr');

    const statusPill = document.getElementById('detailStatusPill');
    const backBtn = document.getElementById('backToListBtn');
    const markPaidBtn = document.getElementById('markPaidBtn');
    const editLink = document.getElementById('editPenaltyLink');
    const deleteBtn = document.getElementById('deletePenaltyBtn');
    const printBtn = document.getElementById('printReceiptBtn');
    const alertBanner = document.getElementById('alertBanner');

    let currentPenaltyId = null;

    function showAlert(msg, type = 'success') {
        alertBanner.textContent = msg;
        alertBanner.className = `alert-banner ${type}`;
    }

    function renderQr(text) {
        const container = document.getElementById('qrReceiptCanvas');
        if (!container) return;
        container.innerHTML = '';
        if (typeof QRCode !== 'undefined') {
            new QRCode(container, {
                text,
                width: 148,
                height: 148,
                colorDark: '#0b6e6e',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        } else {
            container.textContent = text;
        }
    }

    function applyPermissions(permissions, penaltyId, isStudent) {
        const canEdit = Boolean(permissions && permissions.can_edit);
        const canDelete = Boolean(permissions && permissions.can_delete);
        const canMarkPaid = Boolean(permissions && permissions.can_mark_paid);

        if (!canEdit && editLink) editLink.remove();
        if (!canDelete && deleteBtn) deleteBtn.remove();
        if (!canMarkPaid && markPaidBtn) markPaidBtn.remove();

        if (isStudent && backBtn) {
            backBtn.href = 'penaltymy.php';
            backBtn.innerHTML = '&larr; Back to My Penalties';
        }

        if (canEdit && editLink) {
            editLink.style.display = 'inline-flex';
            editLink.href = `penaltyissue.php?edit=${penaltyId}`;
        }
        if (canDelete && deleteBtn) {
            deleteBtn.style.display = 'inline-flex';
        }
        if (canMarkPaid && markPaidBtn) {
            markPaidBtn.style.display = 'inline-flex';
        }
    }

    function populate(data) {
        const p = data.penalty;
        const summary = data.summary || {};
        currentPenaltyId = Number(p.penalty_id);

        const code = p.qr_code || `PEN-${p.penalty_id}`;
        const displayStatus = p.display_status || p.payment_status;
        const fineFormatted = `RM ${Number(p.fine_amount).toFixed(2)}`;

        document.getElementById('detailHeading').textContent = `Penalty details • ${code}`;
        document.getElementById('detailTotalPoints').textContent = `${Number(summary.total_points || 0)} pts`;
        document.getElementById('detailEnforcement').textContent = summary.enforcement_type || 'No active enforcement';
        document.getElementById('detailEndDate').textContent = summary.end_date || '—';

        document.getElementById('detailId').textContent = code;
        document.getElementById('detailStudent').textContent = p.matric_number
            ? `${p.student_name} (${p.matric_number})`
            : p.student_name;
        document.getElementById('detailViolation').textContent = p.violation_name;
        document.getElementById('detailBorrowing').textContent = p.equipment_name
            ? `#${p.borrowing_id} • ${p.equipment_name}`
            : 'Lab Conduct (No equipment loan)';
        document.getElementById('detailPoints').textContent = `+${Number(p.demerit_points)} points`;
        document.getElementById('detailFine').textContent = fineFormatted;

        const issuedAtEl = document.getElementById('detailIssuedAt');
        if (issuedAtEl) issuedAtEl.textContent = p.issued_at_label || '—';

        document.getElementById('detailDueDate').textContent = p.due_date;
        document.getElementById('detailIssuer').textContent = `${p.issued_by_name} (${p.issued_by_role})`;
        document.getElementById('detailRemarks').textContent = p.remarks || 'No additional remarks recorded.';

        statusPill.textContent = displayStatus;
        statusPill.className = `status-pill ${displayStatus.toLowerCase()}`;

        document.getElementById('qrReceiptCode').textContent = code;
        document.getElementById('qrStudentDisplay').textContent = p.matric_number
            ? `${p.student_name} • ${p.matric_number}`
            : p.student_name;
        const vioEl = document.getElementById('qrViolationDisplay');
        if (vioEl) {
            vioEl.textContent = `${p.violation_name} (+${Number(p.demerit_points)} pts)`;
        }
        document.getElementById('qrMetaDisplay').textContent = `${fineFormatted} • Due ${p.due_date} • ${displayStatus}`;

        // QR receipt encodes violation details, fine amount, and payment due date
        const qrPayload = [
            `Receipt:${code}`,
            `Student:${p.matric_number || p.student_id}`,
            `Violation:${p.violation_name}(+${Number(p.demerit_points)}pts)`,
            `Fine:${fineFormatted}`,
            `Due:${p.due_date}`,
            `Status:${displayStatus}`
        ].join('|');
        renderQr(qrPayload);

        if (p.payment_status === 'Paid' && markPaidBtn && document.body.contains(markPaidBtn)) {
            markPaidBtn.disabled = true;
            markPaidBtn.textContent = 'Already Paid';
            markPaidBtn.style.opacity = '0.6';
        }
    }

    let query = '?ajax=1';
    if (idParam) query += `&id=${encodeURIComponent(idParam)}`;
    else if (qrParam) query += `&qr=${encodeURIComponent(qrParam)}`;

    fetch(`penaltydetails.php${query}`)
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;

            applyUserSession(data.user, 'penaltydetails');
            const isStudent = data.user && data.user.role_name === 'Student';

            if (data.status === 'empty') {
                applyPermissions(data.permissions, 0, isStudent);
                showAlert(data.message || 'No penalty records found.', 'error');
                return;
            }

            if (data.status !== 'success' || !data.penalty) {
                showAlert(data.message || 'Unable to load penalty details.', 'error');
                return;
            }

            applyPermissions(data.permissions, data.penalty.penalty_id, isStudent);
            populate(data);
        })
        .catch(() => {
            showAlert('Network error loading penalty details.', 'error');
        });

    if (markPaidBtn) {
        markPaidBtn.addEventListener('click', () => {
            if (!currentPenaltyId) return;
            fetch('penaltydetails.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'mark_paid', penalty_id: currentPenaltyId }),
            })
                .then(res => res.json())
                .then(resp => {
                    if (handleAuthRedirect(resp)) return;
                    if (resp.status === 'success') {
                        showAlert(resp.message || 'Penalty marked as Paid.', 'success');
                        setTimeout(() => window.location.reload(), 700);
                    } else {
                        showAlert(resp.message || 'Action not permitted.', 'error');
                    }
                })
                .catch(() => showAlert('Network error updating penalty.', 'error'));
        });
    }

    if (deleteBtn) {
        deleteBtn.addEventListener('click', () => {
            if (!currentPenaltyId) return;
            if (!confirm('Are you sure you want to delete this penalty record?')) return;

            fetch('penaltydetails.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', penalty_id: currentPenaltyId }),
            })
                .then(res => res.json())
                .then(resp => {
                    if (handleAuthRedirect(resp)) return;
                    if (resp.status === 'success') {
                        window.location.href = resp.redirect || 'penaltylist.php';
                    } else {
                        showAlert(resp.message || 'Failed to delete penalty.', 'error');
                    }
                })
                .catch(() => showAlert('Network error deleting penalty.', 'error'));
        });
    }

    if (printBtn) {
        printBtn.addEventListener('click', () => window.print());
    }
});
