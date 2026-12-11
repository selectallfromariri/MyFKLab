// venue.js - ManageVenue module
// Section: All bookings (bookinglist.php) - "View" dialog

document.addEventListener('DOMContentLoaded', () => {
    const dialog = document.getElementById('bookingDialog');
    if (!dialog) return;

    const set = (id, value) => { document.getElementById(id).textContent = value || '—'; };

    document.querySelectorAll('.js-view-booking').forEach(btn => {
        btn.addEventListener('click', () => {
            const d = btn.dataset;
            set('dlgCode', d.code);
            set('dlgUser', d.user);
            set('dlgMatric', d.matric);
            set('dlgVenue', d.venue);
            set('dlgWorkstation', d.workstation);
            set('dlgDate', d.date);
            set('dlgSlot', d.slot);
            set('dlgPurpose', d.purpose);
            set('dlgStatus', d.status);
            dialog.showModal();
        });
    });

    // click on the backdrop closes the dialog
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
});
