<?php
// module3/borrow_equipment.php
require_once 'config.php';
require_once 'layout.php';

$flashMessage = '';
$flashType    = 'success';

// CREATE: Submit a new borrowing request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_borrowing') {
    $equipmentId      = (int)($_POST['equipment_id'] ?? 0);
    $expectedReturnAt = trim($_POST['expected_return_at'] ?? '');

    if ($equipmentId <= 0 || $expectedReturnAt === '') {
        $flashMessage = 'Please select equipment and an expected return date/time.';
        $flashType    = 'error';
    } else {
        $expectedSql = str_replace('T', ' ', $expectedReturnAt) . ':00';
        $qrCode      = generateBorrowQr($equipmentId, $CURRENT_USER_ID);

        $stmt = $conn->prepare(
            "INSERT INTO borrowing (user_id, equipment_id, requested_at, expected_return_at, qr_code, status)
             VALUES (?, ?, NOW(), ?, ?, 'Pending')"
        );
        $stmt->bind_param('iiss', $CURRENT_USER_ID, $equipmentId, $expectedSql, $qrCode);

        if ($stmt->execute()) {
            $flashMessage = "Borrowing request submitted! Reference QR: {$qrCode}";
        } else {
            $flashMessage = 'Failed to submit request: ' . $conn->error;
            $flashType    = 'error';
        }
        $stmt->close();
    }
}

$search   = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? '');

// Fetch categories for filter dropdown
$categories = [];
$catRes = $conn->query("SELECT category_id, category_name FROM equipment_category ORDER BY category_name ASC");
if ($catRes) {
    while ($c = $catRes->fetch_assoc()) {
        $categories[] = $c;
    }
}

// READ: Fetch equipment with active loan count so available stock is accurate
$sql = "
    SELECT
        e.equipment_id,
        e.equipment_name,
        e.model,
        e.serial_number,
        e.availability_status,
        c.category_name,
        (
            SELECT COUNT(*) FROM borrowing b
            WHERE b.equipment_id = e.equipment_id
              AND b.status IN ('Pending', 'Confirmed', 'Borrowed')
        ) AS active_loans
    FROM equipment e
    LEFT JOIN equipment_category c ON e.category_id = c.category_id
    WHERE e.registration_status = 'Approved'
";

$params = [];
$types  = '';

if ($search !== '') {
    $sql .= " AND (e.equipment_name LIKE ? OR e.serial_number LIKE ? OR e.model LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

if ($category !== '' && $category !== 'ALL') {
    $sql .= " AND c.category_name = ?";
    $params[] = $category;
    $types .= 's';
}

$sql .= " ORDER BY e.equipment_id ASC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$items = [];
$totalAvailableCount = 0;
while ($row = $result->fetch_assoc()) {
    $isAvailable = ($row['availability_status'] === 'Available') && ((int)$row['active_loans'] === 0);
    $row['is_available'] = $isAvailable;
    if ($isAvailable) {
        $totalAvailableCount++;
    }
    $items[] = $row;
}
$stmt->close();

function pickEquipIcon(string $cat): string {
    $k = strtolower($cat);
    if (str_contains($k, 'comp') || str_contains($k, 'laptop')) return '🖥️';
    if (str_contains($k, 'photo') || str_contains($k, 'cam')) return '📷';
    if (str_contains($k, 'head') || str_contains($k, 'audio') || str_contains($k, 'acc')) return '🎧';
    if (str_contains($k, 'proj')) return '📽️';
    return '🧊';
}

renderLayoutStart('Borrow equipment', 'borrow', $flashMessage, $flashType);
?>

<div class="portal-eyebrow">STUDENT / STAFF PORTAL</div>
<h1 class="page-heading">Borrow equipment</h1>
<p class="page-subtitle">Browse available faculty equipment and submit a loan request.</p>

<form method="GET" action="borrow_equipment.php" class="filter-row" id="equipFilterForm">
  <div class="filter-controls">
    <div class="search-box-wrap">
      <span class="search-ico">🔍</span>
      <input
        type="text"
        name="q"
        class="search-input"
        placeholder="Search by equipment name..."
        value="<?= e($search) ?>"
      />
    </div>

    <select name="category" class="filter-select" onchange="document.getElementById('equipFilterForm').submit()">
      <option value="ALL">All equipment</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= e($cat['category_name']) ?>" <?= $category === $cat['category_name'] ? 'selected' : '' ?>>
          <?= e($cat['category_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="items-count-label"><?= (int)$totalAvailableCount ?> items available</div>
</form>

<div class="equipment-grid">
  <?php if (empty($items)): ?>
    <div class="section-card" style="grid-column: 1 / -1;">
      <p class="section-card-sub" style="margin:0;">No equipment matches your current filter.</p>
    </div>
  <?php else: ?>
    <?php foreach ($items as $item):
      $catName = $item['category_name'] ?: 'General';
    ?>
      <article class="equip-card">
        <div>
          <div class="equip-top">
            <div class="equip-icon-box"><?= pickEquipIcon($catName) ?></div>
            <?php if ($item['is_available']): ?>
              <span class="avail-badge">● 1 available</span>
            <?php else: ?>
              <span class="avail-badge unavailable">● <?= e($item['availability_status']) ?></span>
            <?php endif; ?>
          </div>

          <div class="equip-cat"><?= e($catName) ?></div>
          <div class="equip-name"><?= e($item['equipment_name']) ?></div>
          <div class="equip-code"><?= e($item['serial_number']) ?></div>
        </div>

        <div>
          <div class="equip-meta-row">
            <span class="equip-meta-label">Loan period</span>
            <span class="equip-meta-val">Up to 7 days</span>
          </div>

          <button
            type="button"
            class="btn-request"
            <?= $item['is_available'] ? '' : 'disabled' ?>
            onclick="openBorrowModal(
              <?= (int)$item['equipment_id'] ?>,
              '<?= e(addslashes($item['equipment_name'])) ?>',
              '<?= e(addslashes($item['serial_number'])) ?>',
              '<?= e(addslashes($catName)) ?>'
            )"
          >
            Request to borrow
          </button>
        </div>
      </article>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- Request Borrowing Modal -->
<div class="modal-backdrop" id="borrowModal">
  <div class="modal-card">
    <div class="modal-header">
      <div class="modal-title">Request to borrow equipment</div>
      <button type="button" class="flash-close" onclick="closeModal('borrowModal')">✕</button>
    </div>
    <form method="POST" action="borrow_equipment.php">
      <input type="hidden" name="action" value="create_borrowing" />
      <input type="hidden" name="equipment_id" id="borrowEquipmentId" />

      <div class="form-group">
        <div class="form-label">Selected item</div>
        <div id="borrowEquipLabel" style="font-size:12.5px; color:#0f172a; font-weight:500;"></div>
      </div>

      <div class="form-group">
        <label class="form-label" for="expectedReturnInput">Expected return date &amp; time</label>
        <input type="datetime-local" name="expected_return_at" id="expectedReturnInput" class="form-control" required />
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-outline-sm" onclick="closeModal('borrowModal')">Cancel</button>
        <button type="submit" class="btn-primary">Submit Request</button>
      </div>
    </form>
  </div>
</div>

<?php renderLayoutEnd(); ?>