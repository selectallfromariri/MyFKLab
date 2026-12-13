// module3/app.js
function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

document.addEventListener('click', (e) => {
  if (e.target.classList.contains('modal-backdrop')) {
    e.target.classList.remove('open');
  }
});

function openBorrowModal(equipmentId, equipName, equipCode, categoryName) {
  document.getElementById('borrowEquipmentId').value = equipmentId;
  document.getElementById('borrowEquipLabel').textContent = `${equipName} (${equipCode}) — ${categoryName}`;
  const defaultReturn = new Date(Date.now() + 7 * 86400000);
  defaultReturn.setMinutes(defaultReturn.getMinutes() - defaultReturn.getTimezoneOffset());
  document.getElementById('expectedReturnInput').value = defaultReturn.toISOString().slice(0, 16);
  openModal('borrowModal');
}

function openEditBorrowModal(borrowingId, equipName, expectedReturnIso, statusVal) {
  document.getElementById('editBorrowingId').value = borrowingId;
  document.getElementById('editEquipLabel').textContent = equipName;
  document.getElementById('editExpectedReturn').value = expectedReturnIso;
  document.getElementById('editStatusSelect').value = statusVal;
  openModal('editBorrowModal');
}

function openReturnModal(borrowingId, equipName) {
  document.getElementById('returnBorrowingId').value = borrowingId;
  document.getElementById('returnEquipLabel').textContent = equipName;
  const now = new Date();
  now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
  document.getElementById('actualReturnInput').value = now.toISOString().slice(0, 16);
  openModal('returnModal');
}

function checkOptionalLink(event, message) {
  if (event.currentTarget.getAttribute('href').startsWith('../module')) {
    // Allow navigation when integrated; inform user if running standalone
    return true;
  }
  alert(message);
  return false;
}