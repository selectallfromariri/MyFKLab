// Module 3/app.js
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
  const agreeBox = document.getElementById('agreeRulesCheckbox');
  if (agreeBox) agreeBox.checked = false;
  openModal('borrowModal');
}

function openEditBorrowModal(borrowingId, equipName, expectedReturnIso, statusVal) {
  document.getElementById('editBorrowingId').value = borrowingId;
  document.getElementById('editEquipLabel').textContent = equipName;
  document.getElementById('editExpectedReturn').value = expectedReturnIso;
  const sel = document.getElementById('editStatusSelect');
  if (sel) sel.value = statusVal;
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

// Deterministic matrix visual for QR code reference display
function renderQrPatternSvg(text) {
  const size = 15;
  let hash = 2166136261;
  for (let i = 0; i < text.length; i++) {
    hash ^= text.charCodeAt(i);
    hash = Math.imul(hash, 16777619);
  }
  const cell = 8;
  const pad = 12;
  const total = size * cell + pad * 2;
  let rects = '';
  for (let r = 0; r < size; r++) {
    for (let c = 0; c < size; c++) {
      const isFinder =
        (r < 3 && c < 3) ||
        (r < 3 && c >= size - 3) ||
        (r >= size - 3 && c < 3);
      let dark = false;
      if (isFinder) {
        const lr = r < 3 ? r : r - (size - 3);
        const lc = c < 3 ? c : c - (size - 3);
        dark = (lr === 0 || lr === 2 || lc === 0 || lc === 2 || (lr === 1 && lc === 1));
      } else {
        const bit = ((hash >>> ((r * size + c) % 24)) ^ (r * 7 + c * 13)) & 1;
        dark = bit === 1;
      }
      if (dark) {
        const x = pad + c * cell;
        const y = pad + r * cell;
        rects += `<rect x="${x}" y="${y}" width="${cell}" height="${cell}" fill="#0f172a"/>`;
      }
    }
  }
  return `<svg width="${total}" height="${total}" viewBox="0 0 ${total} ${total}" xmlns="http://www.w3.org/2000/svg" style="background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;padding:4px;">${rects}</svg>`;
}

function openQrModal(qrCode, equipName, statusVal, expectedReturnText) {
  const code = qrCode || 'PENDING-QR';
  document.getElementById('qrEquipTitle').textContent = equipName;
  const matrixEl = document.getElementById('qrMatrixBox');
  if (matrixEl) matrixEl.innerHTML = renderQrPatternSvg(code);
  document.getElementById('qrCodeText').textContent = code;
  document.getElementById('qrStatusText').textContent = `Status: ${statusVal}`;
  document.getElementById('qrDueText').textContent = `Expected return: ${expectedReturnText}`;
  openModal('qrModal');
}

function showStandaloneNote(message) {
  alert(message);
  return false;
}