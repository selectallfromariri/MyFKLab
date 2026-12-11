<?php
require_once '../shared/includes/auth.php';
require_role(['Lab Administrator']);

/* ---------- helpers ---------- */
function fetchRows(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

/* Pending booking count for sidebar badge */
$pendingBadgeCount = 0;
$chkBooking = $conn->query("SHOW TABLES LIKE 'booking'");
if ($chkBooking && $chkBooking->num_rows > 0) {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM booking WHERE status = 'Pending'");
    if ($res) {
        $pendingBadgeCount = (int)($res->fetch_assoc()['cnt'] ?? 0);
    }
}

$floorOptions = ['Level 1', 'Level 2', 'Level 3'];

/* Existing lab types + defaults */
$dbTypes = array_column(
    fetchRows($conn, "SELECT DISTINCT lab_type FROM lab_venue WHERE lab_type IS NOT NULL AND lab_type <> '' ORDER BY lab_type ASC"),
    'lab_type'
);
$labTypeOptions = array_values(array_unique(array_merge(
    ['General lab', 'Specialised lab', 'Networking & Security lab', 'AI & Computing lab'],
    $dbTypes
)));

$validStatuses = ['Open', 'Maintenance', 'Closed'];

/* Edit mode if ?id= is passed */
$editId = (int)($_GET['id'] ?? 0);
$isEdit = false;
$currentLocationId = 0;

$form = [
    'venue_name' => '',
    'location'   => 'Level 1',
    'lab_type'   => 'General lab',
    'capacity'   => '40',
    'status'     => 'Open',
];

if ($editId > 0) {
    $existing = fetchRows(
        $conn,
        "SELECT v.venue_id, v.location_id, v.lab_type, v.capacity, v.status,
                l.location_name, l.room_number
           FROM lab_venue v
           LEFT JOIN lab_location l ON l.location_id = v.location_id
          WHERE v.venue_id = ?
          LIMIT 1",
        'i',
        [$editId]
    );

    if ($existing) {
        $row = $existing[0];
        $isEdit = true;
        $currentLocationId = (int)($row['location_id'] ?? 0);

        $detectedFloor = 'Level 1';
        $roomRaw = trim((string)($row['room_number'] ?? ''));
        foreach ($floorOptions as $floor) {
            if (strcasecmp($roomRaw, $floor) === 0 || stripos($roomRaw, $floor) !== false) {
                $detectedFloor = $floor;
                break;
            }
        }

        $form = [
            'venue_name' => (string)($row['location_name'] ?? ''),
            'location'   => $detectedFloor,
            'lab_type'   => (string)($row['lab_type'] ?? 'General lab'),
            'capacity'   => (string)($row['capacity'] ?? '40'),
            'status'     => in_array($row['status'] ?? 'Open', $validStatuses, true) ? $row['status'] : 'Open',
        ];
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    if (!$ok) {
        $errors['general'] = 'Invalid form token. Please refresh and try again.';
    } else {
        $form['venue_name'] = trim($_POST['venue_name'] ?? '');
        $form['location']   = trim($_POST['location'] ?? '');
        $form['lab_type']   = trim($_POST['lab_type'] ?? '');
        $form['capacity']   = trim($_POST['capacity'] ?? '');
        $form['status']     = trim($_POST['status'] ?? 'Open');

        if ($form['venue_name'] === '') {
            $errors['venue_name'] = 'Venue name is required.';
        } elseif (mb_strlen($form['venue_name']) > 120) {
            $errors['venue_name'] = 'Venue name must not exceed 120 characters.';
        }

        if (!in_array($form['location'], $floorOptions, true)) {
            $errors['location'] = 'Please select a floor level (Level 1 to Level 3).';
        }

        if ($form['lab_type'] === '') {
            $errors['lab_type'] = 'Lab type is required.';
        }

        if ($form['capacity'] === '' || !ctype_digit($form['capacity']) || (int)$form['capacity'] < 1 || (int)$form['capacity'] > 500) {
            $errors['capacity'] = 'Enter a valid seating capacity (1–500).';
        }

        if (!in_array($form['status'], $validStatuses, true)) {
            $errors['status'] = 'Please choose a valid status.';
        }

        if (!$errors) {
            $capInt      = (int)$form['capacity'];
            $venueName   = $form['venue_name'];
            $chosenFloor = $form['location'];

            try {
                $conn->begin_transaction();

                if ($isEdit && $editId > 0) {
                    if ($currentLocationId > 0) {
                        $updLoc = $conn->prepare("UPDATE lab_location SET location_name = ?, room_number = ? WHERE location_id = ?");
                        $updLoc->bind_param('ssi', $venueName, $chosenFloor, $currentLocationId);
                        $updLoc->execute();
                        $locationIdInt = $currentLocationId;
                    } else {
                        $insLoc = $conn->prepare("INSERT INTO lab_location (location_name, room_number) VALUES (?, ?)");
                        $insLoc->bind_param('ss', $venueName, $chosenFloor);
                        $insLoc->execute();
                        $locationIdInt = (int)$conn->insert_id;
                    }

                    $stmt = $conn->prepare(
                        "UPDATE lab_venue SET location_id = ?, lab_type = ?, capacity = ?, status = ? WHERE venue_id = ?"
                    );
                    $stmt->bind_param('isisi', $locationIdInt, $form['lab_type'], $capInt, $form['status'], $editId);
                    $stmt->execute();

                    $_SESSION['flash'] = [
                        'type'  => 'success',
                        'title' => 'Venue updated',
                        'msg'   => 'The venue details were updated successfully.',
                    ];
                } else {
                    $insLoc = $conn->prepare("INSERT INTO lab_location (location_name, room_number) VALUES (?, ?)");
                    $insLoc->bind_param('ss', $venueName, $chosenFloor);
                    $insLoc->execute();
                    $locationIdInt = (int)$conn->insert_id;

                    $stmt = $conn->prepare(
                        "INSERT INTO lab_venue (location_id, lab_type, capacity, status) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->bind_param('isis', $locationIdInt, $form['lab_type'], $capInt, $form['status']);
                    $stmt->execute();

                    $_SESSION['flash'] = [
                        'type'  => 'success',
                        'title' => 'Venue saved',
                        'msg'   => 'The new computing lab has been added to the booking system.',
                    ];
                }

                $conn->commit();
                header('Location: venuelist.php');
                exit;
            } catch (Throwable $ex) {
                try { $conn->rollback(); } catch (Throwable $ignore) {}
                $errors['general'] = 'Unable to save venue right now. Please check your database constraints and try again.';
            }
        }
    }
}

$pageTitle = $isEdit ? 'Edit venue' : 'Add venue';
include '../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">

<nav class="venue-breadcrumb" aria-label="Breadcrumb">
  <a href="venuelist.php">Lab venues</a>
  <span>/</span>
  <span><?= e($pageTitle) ?></span>
</nav>

<div class="venue-page-head">
  <div>
    <h1 class="venue-title"><?= e($pageTitle) ?></h1>
    <p class="venue-subtitle">
      <?= $isEdit ? 'Update computing lab details, capacity and availability.' : 'Add a new computing lab to the booking system.' ?>
    </p>
  </div>
</div>

<?php if (!empty($errors['general'])): ?>
  <div class="venue-banner venue-banner-error" role="alert">
    <div class="venue-banner-left">
      <div class="venue-banner-title"><?= e($errors['general']) ?></div>
    </div>
  </div>
<?php endif; ?>

<section class="vform-card" aria-label="Venue information">
  <div class="vform-card-head">
    <h2>Venue information</h2>
    <p>Fields marked with <span class="vform-req">*</span> are required.</p>
  </div>

  <form method="post" action="<?= $isEdit ? 'venueform.php?id=' . $editId : 'venueform.php' ?>" novalidate>
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

    <div class="vform-grid">
      <!-- Venue name -->
      <div class="vform-field">
        <label for="venue_name">Venue name <span class="vform-req">*</span></label>
        <input
          type="text"
          id="venue_name"
          name="venue_name"
          value="<?= e($form['venue_name']) ?>"
          placeholder="e.g. Networking Lab"
          class="<?= isset($errors['venue_name']) ? 'is-invalid' : '' ?>"
          required
        >
        <?php if (isset($errors['venue_name'])): ?>
          <span class="vform-error"><?= e($errors['venue_name']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Location (Floor Level 1 - 3) -->
      <div class="vform-field">
        <label for="location">Location <span class="vform-req">*</span></label>
        <select
          id="location"
          name="location"
          class="<?= isset($errors['location']) ? 'is-invalid' : '' ?>"
          required
        >
          <?php foreach ($floorOptions as $floorOpt): ?>
            <option value="<?= e($floorOpt) ?>" <?= $form['location'] === $floorOpt ? 'selected' : '' ?>>
              <?= e($floorOpt) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['location'])): ?>
          <span class="vform-error"><?= e($errors['location']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Lab type -->
      <div class="vform-field">
        <label for="lab_type">Lab type <span class="vform-req">*</span></label>
        <select
          id="lab_type"
          name="lab_type"
          class="<?= isset($errors['lab_type']) ? 'is-invalid' : '' ?>"
          required
        >
          <?php foreach ($labTypeOptions as $typeOpt): ?>
            <option value="<?= e($typeOpt) ?>" <?= $form['lab_type'] === $typeOpt ? 'selected' : '' ?>>
              <?= e($typeOpt) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['lab_type'])): ?>
          <span class="vform-error"><?= e($errors['lab_type']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Capacity -->
      <div class="vform-field">
        <label for="capacity">Capacity <span class="vform-req">*</span></label>
        <input
          type="number"
          id="capacity"
          name="capacity"
          min="1"
          max="500"
          step="1"
          value="<?= e($form['capacity']) ?>"
          placeholder="40"
          class="<?= isset($errors['capacity']) ? 'is-invalid' : '' ?>"
          required
        >
        <?php if (isset($errors['capacity'])): ?>
          <span class="vform-error"><?= e($errors['capacity']) ?></span>
        <?php endif; ?>
      </div>

      <!-- Status -->
      <div class="vform-field vform-field-half">
        <label for="status">Status <span class="vform-req">*</span></label>
        <select
          id="status"
          name="status"
          class="<?= isset($errors['status']) ? 'is-invalid' : '' ?>"
          required
        >
          <?php foreach ($validStatuses as $stOpt): ?>
            <option value="<?= e($stOpt) ?>" <?= $form['status'] === $stOpt ? 'selected' : '' ?>>
              <?= e($stOpt) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['status'])): ?>
          <span class="vform-error"><?= e($errors['status']) ?></span>
        <?php endif; ?>
      </div>
    </div>

    <div class="vform-footer">
      <a href="venuelist.php" class="vform-btn-cancel">Cancel</a>
      <button type="submit" class="vform-btn-save">
        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <polyline points="20 6 9 17 4 12"/>
        </svg>
        <span><?= $isEdit ? 'Update venue' : 'Save venue' ?></span>
      </button>
    </div>
  </form>
</section>

<?php include '../shared/includes/footer.php'; ?>