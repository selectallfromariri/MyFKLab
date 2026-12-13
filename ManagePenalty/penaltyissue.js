// Issue / Edit Penalty Form Connected to penaltyissue.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    const form = document.getElementById('penaltyForm');
    const studentSelect = document.getElementById('studentId');
    const violationSelect = document.getElementById('violation');
    const pointsInput = document.getElementById('demeritPoints');
    const fineInput = document.getElementById('fineAmount');
    const borrowingSelect = document.getElementById('borrowing');
    const dueDateInput = document.getElementById('dueDate');
    const remarksInput = document.getElementById('remarks');
    const alertBanner = document.getElementById('alertBanner');
    const submitBtn = document.getElementById('submitPenaltyBtn');

    const previewStudent = document.getElementById('previewStudent');
    const previewViolation = document.getElementById('previewViolation');
    const previewPoints = document.getElementById('previewPoints');
    const previewFine = document.getElementById('previewFine');

    let violationsMap = {};
    let allBorrowings = [];

    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit') ? Number(params.get('edit')) : 0;

    if (dueDateInput && !dueDateInput.value) {
        const nextWeek = new Date();
        nextWeek.setDate(nextWeek.getDate() + 7);
        dueDateInput.value = nextWeek.toISOString().split('T')[0];
    }

    function showAlert(msg, type = 'success') {
        alertBanner.textContent = msg;
        alertBanner.className = `alert-banner ${type}`;
    }

    function updatePreview() {
        const stuOpt = studentSelect.options[studentSelect.selectedIndex];
        const vioOpt = violationSelect.options[violationSelect.selectedIndex];
        previewStudent.textContent = (stuOpt && stuOpt.value) ? stuOpt.text : '—';
        previewViolation.textContent = (vioOpt && vioOpt.value) ? vioOpt.text : '—';
        previewPoints.textContent = `${Number(pointsInput.value || 0)} pts`;
        previewFine.textContent = `RM ${Number(fineInput.value || 0).toFixed(2)}`;
    }

    function populateBorrowings(selectedStudentId, selectedBorrowingId = '') {
        const filtered = selectedStudentId
            ? allBorrowings.filter(b => String(b.student_id) === String(selectedStudentId))
            : allBorrowings;

        borrowingSelect.innerHTML = '<option value="">-- None (Lab Conduct Penalty) --</option>' +
            filtered.map(b => {
                const label = `#${b.borrowing_id} • ${b.equipment_name} (${b.status})`;
                return `<option value="${b.borrowing_id}">${escapeHtml(label)}</option>`;
            }).join('');

        if (selectedBorrowingId) {
            borrowingSelect.value = String(selectedBorrowingId);
        }
    }

    function syncViolationPoints(autoSuggestFine = false) {
        const vid = violationSelect.value;
        const rule = violationsMap[vid];
        if (rule) {
            pointsInput.value = rule.demerit_points;
            if (autoSuggestFine && !editId) {
                const suggested = Number(rule.demerit_points) >= 20 ? 150 : (Number(rule.demerit_points) >= 15 ? 25 : 10);
                fineInput.value = suggested.toFixed(2);
            }
        }
        updatePreview();
    }

    // Load form options & optional edit record from penaltyissue.php
    const fetchUrl = editId > 0 ? `penaltyissue.php?edit=${editId}` : 'penaltyissue.php';
    fetch(fetchUrl)
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;
            if (data.status !== 'success') {
                showAlert(data.message || 'Unable to load penalty form.', 'error');
                return;
            }

            applyUserSession(data.user, 'penaltyissue');

            // Populate Students
            const students = data.students || [];
            if (students.length === 0) {
                studentSelect.innerHTML = '<option value="">No registered students found</option>';
            } else {
                studentSelect.innerHTML = '<option value="">-- Select student --</option>' +
                    students.map(s => {
                        const label = s.matric_number ? `${s.name} (${s.matric_number})` : s.name;
                        return `<option value="${s.user_id}">${escapeHtml(label)}</option>`;
                    }).join('');
            }

            // Populate Violations & Tariff Guide
            const violations = data.violations || [];
            violationsMap = {};
            violationSelect.innerHTML = violations.map(v => {
                violationsMap[String(v.violation_type_id)] = v;
                return `<option value="${v.violation_type_id}">${escapeHtml(v.type_name)}</option>`;
            }).join('');

            const tariffList = document.querySelector('.tariff-list');
            if (tariffList && violations.length) {
                tariffList.innerHTML = violations.map(v => {
                    const isDanger = Number(v.demerit_points) >= 20;
                    return `
                        <div class="tariff-item">
                            <div>
                                <strong>${escapeHtml(v.type_name)}</strong>
                                <span>${escapeHtml(v.description || '')}</span>
                            </div>
                            <span class="tariff-badge ${isDanger ? 'danger' : ''}">${Number(v.demerit_points)} pts</span>
                        </div>
                    `;
                }).join('');
            }

            allBorrowings = data.borrowings || [];
            populateBorrowings('');

            // Edit Mode pre-fill
            if (editId > 0 && data.penalty) {
                const p = data.penalty;
                const code = p.qr_code || `PEN-${p.penalty_id}`;
                document.getElementById('formPageTitle').textContent = `Edit penalty (${code})`;
                document.getElementById('topbarCrumb').textContent = `Edit penalty • ${code}`;
                submitBtn.textContent = 'Save Changes';

                studentSelect.value = String(p.student_id);
                violationSelect.value = String(p.violation_type_id);
                fineInput.value = Number(p.fine_amount).toFixed(2);
                dueDateInput.value = p.due_date;
                remarksInput.value = p.remarks || '';
                populateBorrowings(p.student_id, p.borrowing_id || '');
                syncViolationPoints(false);
            } else {
                syncViolationPoints(true);
            }

            updatePreview();
        })
        .catch(() => {
            showAlert('Network error loading form options.', 'error');
        });

    studentSelect.addEventListener('change', () => {
        populateBorrowings(studentSelect.value);
        updatePreview();
    });

    violationSelect.addEventListener('change', () => syncViolationPoints(true));
    fineInput.addEventListener('input', updatePreview);

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (!studentSelect.value) {
            showAlert('Please select a student.', 'error');
            return;
        }

        submitBtn.disabled = true;
        const payload = {
            penalty_id: editId,
            student_id: Number(studentSelect.value),
            violation_type_id: Number(violationSelect.value),
            borrowing_id: borrowingSelect.value || '',
            fine_amount: Number(fineInput.value || 0),
            due_date: dueDateInput.value,
            remarks: remarksInput.value.trim(),
        };

        fetch('penaltyissue.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        })
            .then(res => res.json())
            .then(resp => {
                submitBtn.disabled = false;
                if (handleAuthRedirect(resp)) return;
                if (resp.status === 'success') {
                    showAlert(resp.message || 'Penalty saved successfully.', 'success');
                    if (resp.penalty_id) {
                        setTimeout(() => {
                            window.location.href = `penaltydetails.html?id=${resp.penalty_id}`;
                        }, 900);
                    }
                } else {
                    showAlert(resp.message || 'Failed to save penalty.', 'error');
                }
            })
            .catch(() => {
                submitBtn.disabled = false;
                showAlert('Network error submitting penalty.', 'error');
            });
    });
});
