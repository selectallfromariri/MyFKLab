// Issue / Edit Penalty Form Interactions
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('penaltyForm');
    const studentIdInput = document.getElementById('studentId');
    const violationSelect = document.getElementById('violation');
    const pointsInput = document.getElementById('demeritPoints');
    const fineInput = document.getElementById('fineAmount');
    const dueDateInput = document.getElementById('dueDate');
    const alertBanner = document.getElementById('alertBanner');

    const previewStudent = document.getElementById('previewStudent');
    const previewViolation = document.getElementById('previewViolation');
    const previewPoints = document.getElementById('previewPoints');
    const previewFine = document.getElementById('previewFine');

    const tariffDefaults = {
        'Late Return': { points: 5, fine: 10.00 },
        'Lab Policy Breach': { points: 10, fine: 25.00 },
        'Hardware Damage Loss': { points: 20, fine: 150.00 }
    };

    // Default due date to +7 days
    if (dueDateInput && !dueDateInput.value) {
        const nextWeek = new Date();
        nextWeek.setDate(nextWeek.getDate() + 7);
        dueDateInput.value = nextWeek.toISOString().split('T')[0];
    }

    // Check if opened in edit mode (?edit=PEN-XXXX)
    const params = new URLSearchParams(window.location.search);
    const editId = params.get('edit');
    if (editId) {
        document.getElementById('formPageTitle').textContent = `Edit penalty (${editId})`;
        document.getElementById('topbarCrumb').textContent = `Edit penalty • ${editId}`;
        document.getElementById('submitPenaltyBtn').textContent = 'Save Changes';
        if (!studentIdInput.value) studentIdInput.value = 'CB22045';
    }

    function updatePreview() {
        previewStudent.textContent = studentIdInput.value.trim() || '—';
        previewViolation.textContent = violationSelect.value;
        previewPoints.textContent = `${Number(pointsInput.value || 0)} pts`;
        previewFine.textContent = `RM ${Number(fineInput.value || 0).toFixed(2)}`;
    }

    violationSelect.addEventListener('change', () => {
        const preset = tariffDefaults[violationSelect.value];
        if (preset) {
            pointsInput.value = preset.points;
            fineInput.value = preset.fine.toFixed(2);
        }
        updatePreview();
    });

    [studentIdInput, pointsInput, fineInput].forEach(el => {
        el.addEventListener('input', updatePreview);
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const sid = studentIdInput.value.trim();
        if (!sid) {
            alertBanner.textContent = 'Please enter a valid Student ID.';
            alertBanner.className = 'alert-banner error';
            return;
        }
        alertBanner.textContent = editId
            ? `Penalty ${editId} updated successfully.`
            : `Penalty submitted for student ${sid}.`;
        alertBanner.className = 'alert-banner success';
        updatePreview();
    });

    updatePreview();
});
