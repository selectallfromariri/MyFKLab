// Penalty Details, QR Receipt Generation & Actions
document.addEventListener('DOMContentLoaded', () => {
    const recordsById = {
        'PEN-1042': {
            id: 'PEN-1042', student: 'Nurul Aina', matric: 'CB22045',
            violation: 'Late Return', borrowing: 'IoT Kits',
            points: 5, totalPoints: 15, enforcement: 'Booking Restricted', endDate: '2026-12-22',
            fine: 20.00, dueDate: '2026-12-18', status: 'Unpaid',
            remarks: 'Equipment returned 2 days past scheduled return slot without prior extension approval.'
        },
        'PEN-1041': {
            id: 'PEN-1041', student: 'Muhammad Haziq', matric: 'CA21088',
            violation: 'Hardware Damage Loss', borrowing: 'VR Headsets',
            points: 20, totalPoints: 25, enforcement: 'Loan Suspended', endDate: '2026-12-28',
            fine: 150.00, dueDate: '2026-12-08', status: 'Overdue',
            remarks: 'Controller strap damaged and missing USB-C charging cable upon return inspection.'
        },
        'PEN-1040': {
            id: 'PEN-1040', student: 'Siti Khadijah', matric: 'CD23012',
            violation: 'Lab Policy Breach', borrowing: 'Testing Tools',
            points: 10, totalPoints: 10, enforcement: 'Warning Only', endDate: '—',
            fine: 25.00, dueDate: '2026-12-10', status: 'Paid',
            remarks: 'Food and beverages brought into Networking Lab workstation area.'
        }
    };

    const params = new URLSearchParams(window.location.search);
    const idParam = params.get('id') || 'PEN-1042';
    const record = recordsById[idParam] || { ...recordsById['PEN-1042'], id: idParam };

    const statusPill = document.getElementById('detailStatusPill');
    const markPaidBtn = document.getElementById('markPaidBtn');
    const deleteBtn = document.getElementById('deletePenaltyBtn');
    const printBtn = document.getElementById('printReceiptBtn');
    const alertBanner = document.getElementById('alertBanner');
    const editLink = document.getElementById('editPenaltyLink');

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

    function populate() {
        document.getElementById('detailHeading').textContent = `Penalty details • ${record.id}`;
        document.getElementById('detailTotalPoints').textContent = `${record.totalPoints} pts`;
        document.getElementById('detailEnforcement').textContent = record.enforcement;
        document.getElementById('detailEndDate').textContent = record.endDate;

        document.getElementById('detailId').textContent = record.id;
        document.getElementById('detailStudent').textContent = `${record.student} (${record.matric})`;
        document.getElementById('detailViolation').textContent = record.violation;
        document.getElementById('detailBorrowing').textContent = record.borrowing;
        document.getElementById('detailPoints').textContent = `+${record.points} points`;
        document.getElementById('detailFine').textContent = `RM ${record.fine.toFixed(2)}`;
        document.getElementById('detailDueDate').textContent = record.dueDate;
        document.getElementById('detailRemarks').textContent = record.remarks;

        if (editLink) editLink.href = `penaltyissue.html?edit=${record.id}`;

        statusPill.textContent = record.status;
        statusPill.className = `status-pill ${record.status.toLowerCase()}`;

        document.getElementById('qrReceiptCode').textContent = record.id;
        document.getElementById('qrStudentDisplay').textContent = `${record.student} • ${record.matric}`;
        document.getElementById('qrMetaDisplay').textContent = `RM ${record.fine.toFixed(2)} • ${record.status}`;

        renderQr(`MYFKLAB|${record.id}|${record.matric}|RM${record.fine.toFixed(2)}|${record.status}`);

        if (record.status === 'Paid' && markPaidBtn) {
            markPaidBtn.disabled = true;
            markPaidBtn.textContent = 'Already Paid';
            markPaidBtn.style.opacity = '0.6';
        }
    }

    if (markPaidBtn) {
        markPaidBtn.addEventListener('click', () => {
            record.status = 'Paid';
            populate();
            showAlert(`Penalty ${record.id} marked as Paid.`, 'success');
        });
    }

    if (deleteBtn) {
        deleteBtn.addEventListener('click', () => {
            if (confirm(`Delete penalty record ${record.id}?`)) {
                window.location.href = 'penaltylist.html';
            }
        });
    }

    if (printBtn) {
        printBtn.addEventListener('click', () => window.print());
    }

    populate();
});
