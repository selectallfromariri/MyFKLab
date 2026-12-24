// Issue / Edit Penalty Form Connected to penaltyissue.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    const form = document.getElementById('penaltyForm');
    const studentInput = document.getElementById('studentLookup');
    const studentDatalist = document.getElementById('studentOptions');
    const violationSelect = document.getElementById('violation');
    const pointsInput = document.getElementById('demeritPoints');
    const fineInput = document.getElementById('fineAmount');
    const borrowingSelect = document.getElementById('borrowing');
    const dueDateInput = document.getElementById('dueDate');
    const remarksInput = document.getElementById('remarks');
    const alertBanner = document.getElementById('alertBanner');
    const thresholdBanner = document.getElementById('thresholdBanner');
    const submitBtn = document.getElementById('submitPenaltyBtn');
    const loggedReturnsBody = document.getElementById('loggedReturnsBody');

    const previewStudent = document.getElementById('previewStudent');
    const previewViolation = document.getElementById('previewViolation');
    const previewPoints = document.getElementById('previewPoints');
    const previewProjected = document.getElementById('previewProjected');
    const previewFine = document.getElementById('previewFine');

    let studentsList = [];
    let violationsList = [];
    let violationsMap = {};
    let allBorrowings = [];
    let loggedReturns = [];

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

    function findMatchedStudent(raw) {
        const val = (raw || '').trim().toUpperCase();
        if (!val) return null;
        return studentsList.find(s =>
            String(s.user_id) === val ||
            (s.matric_number && s.matric_number.toUpperCase() === val)
        ) || null;
    }

    function updatePreview() {
        const matched = findMatchedStudent(studentInput.value);
        const vioOpt = violationSelect.options[violationSelect.selectedIndex];
        const addedPts = Number(pointsInput.value || 0);

        previewStudent.textContent = matched
            ? `${matched.name} (${matched.matric_number || matched.user_id})`
            : (studentInput.value.trim() || '—');
        previewViolation.textContent = (vioOpt && vioOpt.value) ? vioOpt.text : '—';
        previewPoints.textContent = `+${addedPts} pts`;
        previewFine.textContent = `RM ${Number(fineInput.value || 0).toFixed(2)}`;

        if (matched && !editId) {
            const currentPts = Number(matched.current_points || 0);
            previewProjected.textContent = `${currentPts} → ${currentPts + addedPts} pts`;
        } else {
            previewProjected.textContent = '—';
        }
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

    function renderLoggedReturns() {
        if (!loggedReturnsBody) return;
        if (loggedReturns.length === 0) {
            loggedReturnsBody.innerHTML = '<tr><td colspan="5" class="empty-cell">No unpenalized damaged, missing, or overdue returns found.</td></tr>';
            return;
        }

        loggedReturnsBody.innerHTML = loggedReturns.map((r, idx) => {
            const issue = r.return_condition && r.return_condition !== 'Good'
                ? r.return_condition
                : (r.borrowing_status === 'Missing' ? 'Missing' : 'Late Return');
            const isDamage = issue === 'Severe Damage' || issue === 'Missing' || issue === 'Minor Damage';
            return `
                <tr>
                    <td><span class="serial-badge">#${r.borrowing_id}</span></td>
                    <td>
                        <span class="cell-primary">${escapeHtml(r.student_name)}</span>
                        <span class="cell-secondary">${escapeHtml(r.matric_number || `User #${r.student_id}`)}</span>
                    </td>
                    <td>${escapeHtml(r.equipment_name)}</td>
                    <td><span class="status-pill ${isDamage ? 'overdue' : 'warning'}">${escapeHtml(issue)}</span></td>
                    <td>
                        <button type="button" class="btn-xs btn-xs-teal use-return-btn" data-index="${idx}">Use in form</button>
                    </td>
                </tr>
            `;
        }).join('');

        document.querySelectorAll('.use-return-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const row = loggedReturns[Number(btn.getAttribute('data-index'))];
                if (!row) return;

                studentInput.value = row.matric_number || String(row.student_id);
                populateBorrowings(row.student_id, row.borrowing_id);

                // Match violation type automatically (Damage/Missing vs Late Return)
                const isDamage = (row.return_condition && row.return_condition !== 'Good') || row.borrowing_status === 'Missing';
                const targetVio = violationsList.find(v =>
                    isDamage ? /damage|loss/i.test(v.type_name) : /late/i.test(v.type_name)
                );
                if (targetVio) {
                    violationSelect.value = String(targetVio.violation_type_id);
                    syncViolationPoints(true);
                }

                if (row.condition_notes) {
                    remarksInput.value = row.condition_notes;
                } else {
                    remarksInput.value = isDamage
                        ? `Return condition: ${row.return_condition || row.borrowing_status} (${row.equipment_name})`
                        : `Late return for borrowing #${row.borrowing_id} (${row.equipment_name})`;
                }

                updatePreview();
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
    }

    const fetchUrl = editId > 0 ? `penaltyissue.php?ajax=1&edit=${editId}` : 'penaltyissue.php?ajax=1';
    fetch(fetchUrl)
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;
            if (data.status !== 'success') {
                showAlert(data.message || 'Unable to load penalty form.', 'error');
                return;
            }

            applyUserSession(data.user, 'penaltyissue');

            studentsList = data.students || [];
            if (studentDatalist) {
                studentDatalist.innerHTML = studentsList.map(s => {
                    const code = s.matric_number || String(s.user_id);
                    return `<option value="${escapeHtml(code)}">${escapeHtml(s.name)} (${Number(s.current_points || 0)} pts)</option>`;
                }).join('');
            }

            violationsList = data.violations || [];
            violationsMap = {};
            violationSelect.innerHTML = violationsList.map(v => {
                violationsMap[String(v.violation_type_id)] = v;
                return `<option value="${v.violation_type_id}">${escapeHtml(v.type_name)}</option>`;
            }).join('');

            const tariffList = document.querySelector('.tariff-list');
            if (tariffList && violationsList.length) {
                tariffList.innerHTML = violationsList.map(v => {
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

            loggedReturns = data.logged_returns || [];
            renderLoggedReturns();

            if (editId > 0 && data.penalty) {
                const p = data.penalty;
                const code = p.qr_code || `PEN-${p.penalty_id}`;
                document.getElementById('formPageTitle').textContent = `Edit penalty (${code})`;
                document.getElementById('topbarCrumb').textContent = `Edit penalty • ${code}`;
                submitBtn.textContent = 'Save Changes';

                studentInput.value = p.matric_number || String(p.student_id);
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

    studentInput.addEventListener('input', () => {
        const matched = findMatchedStudent(studentInput.value);
        populateBorrowings(matched ? matched.user_id : '');
        updatePreview();
    });

    violationSelect.addEventListener('change', () => syncViolationPoints(true));
    fineInput.addEventListener('input', updatePreview);

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        thresholdBanner.style.display = 'none';

        const lookupVal = studentInput.value.trim();
        if (!lookupVal) {
            showAlert('Please enter a Student ID or Matric Number.', 'error');
            return;
        }

        submitBtn.disabled = true;
        const payload = {
            penalty_id: editId,
            student_lookup: lookupVal,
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

                    // Alternative Flow A1: Inform user if enforcement threshold reached / privileges revoked
                    const enf = resp.enforcement;
                    if (enf && (enf.threshold_crossed || Number(enf.revoke_borrowing) === 1 || Number(enf.revoke_booking) === 1)) {
                        const endLabel = enf.end_date ? `until ${enf.end_date}` : 'for the entire study duration';
                        thresholdBanner.textContent = `Enforcement Threshold (${enf.total_points} pts): ${enf.enforcement_type} (${endLabel}).`;
                        thresholdBanner.style.display = 'block';
                    }

                    if (resp.penalty_id) {
                        setTimeout(() => {
                            window.location.href = `penaltydetails.php?id=${resp.penalty_id}`;
                        }, 1600);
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
