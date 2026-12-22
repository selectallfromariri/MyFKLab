<?php
// module1/equipment_view.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($isAjax) {
    ini_set('display_errors', '0');
    ob_start();
}

require_once '../shared/includes/db.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $host = defined('DB_HOST') ? DB_HOST : ($servername ?? ($host ?? 'localhost'));
    $db   = defined('DB_NAME') ? DB_NAME : ($dbname ?? ($database ?? 'myfklab'));
    $user = defined('DB_USER') ? DB_USER : ($username ?? ($user ?? 'root'));
    $pass = defined('DB_PASS') ? DB_PASS : ($password ?? ($pass ?? ''));

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    } catch (Exception $e) {
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
            exit;
        }
        die('Database connection failed.');
    }
}

// Handle AJAX JSON Request
if ($isAjax) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    $code = trim($_GET['code'] ?? '');
    if ($code === '') {
        echo json_encode(['status' => 'error', 'message' => 'No QR code provided.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT 
                e.equipment_id,
                e.equipment_name,
                e.model,
                e.serial_number,
                e.availability_status,
                e.registration_status,
                e.qr_code,
                e.approved_at,
                c.category_name,
                c.description AS category_description,
                l.location_name,
                l.room_number,
                owner.name AS owner_name,
                owner.email AS owner_email
            FROM equipment e
            INNER JOIN equipment_category c ON e.category_id = c.category_id
            INNER JOIN lab_location l ON e.location_id = l.location_id
            LEFT JOIN users owner ON e.owner_id = owner.user_id
            WHERE e.qr_code = ? AND e.registration_status = 'Approved'
            LIMIT 1
        ");
        $stmt->execute([$code]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$item) {
            echo json_encode(['status' => 'error', 'message' => 'Equipment QR tag not found or not yet approved.']);
            exit;
        }

        echo json_encode([
            'status'    => 'success',
            'equipment' => $item
        ]);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => 'Server error while retrieving equipment details.']);
    }
    exit;
}

// Context-aware CTA button
$ctaHref  = '/MyFKLabCombine/module1/login.php';
$ctaLabel = 'Log in to MyFKLab to borrow';

if (isset($_SESSION['user_id'])) {
    if (($_SESSION['role_name'] ?? '') === 'Student') {
        $ctaHref  = '/MyFKLabCombine/module3/borrow_equipment.php';
        $ctaLabel = 'Go to Browse Equipment';
    } else {
        $ctaHref  = '/MyFKLabCombine/module1/equipment.php';
        $ctaLabel = 'Back to Equipment Inventory';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipment Asset Tag | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
        body { background: #f4f7f8; color: #111827; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { width: 100%; max-width: 480px; background: #fff; border-radius: 18px; border: 1px solid #e6eaed; overflow: hidden; box-shadow: 0 12px 30px rgba(0,0,0,0.06); }
        .card-top { background: linear-gradient(135deg, #0b6e6e, #075353); color: #fff; padding: 22px 24px; border-bottom: 4px solid #f4c44e; }
        .card-top span { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.8px; opacity: 0.85; display: block; }
        .card-top h1 { font-size: 1.3rem; margin-top: 4px; }
        .card-body { padding: 24px; display: flex; flex-direction: column; gap: 14px; }
        .status-banner { display: flex; align-items: center; justify-content: space-between; background: #f8fafb; border: 1px solid #e6eaed; padding: 12px 14px; border-radius: 10px; }
        .pill { padding: 4px 12px; border-radius: 20px; font-size: 0.78rem; font-weight: 700; }
        .pill.available { background: #e6f4f4; color: #0b6e6e; }
        .pill.other { background: #fef6df; color: #946800; }
        .spec-row { display: flex; justify-content: space-between; gap: 12px; padding-bottom: 10px; border-bottom: 1px solid #f1f5f9; font-size: 0.86rem; }
        .spec-row span { color: #6b7280; }
        .spec-row strong { color: #111827; text-align: right; }
        .btn-login { display: block; text-align: center; background: #0b6e6e; color: #fff; text-decoration: none; padding: 11px; border-radius: 10px; font-size: 0.86rem; font-weight: 600; margin-top: 6px; transition: background 0.15s ease; }
        .btn-login:hover { background: #075353; }
    </style>
</head>
<body>
    <div class="card">
        <div class="card-top">
            <span>UMPSA Faculty of Computing &bull; Verified Asset</span>
            <h1 id="eqTitle">Loading asset...</h1>
        </div>
        <div class="card-body" id="cardBody">
            <p style="color:#6b7280;font-size:0.86rem;">Retrieving equipment specifications...</p>
        </div>
    </div>

    <script>
        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        const ctaHref  = <?= json_encode($ctaHref) ?>;
        const ctaLabel = <?= json_encode($ctaLabel) ?>;

        const params = new URLSearchParams(window.location.search);
        const code   = params.get('code') || '';
        const bodyEl = document.getElementById('cardBody');

        fetch(`/MyFKLabCombine/module1/equipment_view.php?code=${encodeURIComponent(code)}&ajax=1`, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (data.status !== 'success') {
                    document.getElementById('eqTitle').textContent = 'Invalid QR Tag';
                    bodyEl.innerHTML = `<p style="color:#b91c1c;font-size:0.86rem;">${escapeHtml(data.message)}</p>`;
                    return;
                }
                const eq = data.equipment;
                const isAvail = eq.availability_status === 'Available';
                document.getElementById('eqTitle').textContent = eq.equipment_name;

                bodyEl.innerHTML = `
                    <div class="status-banner">
                        <span style="font-size:0.82rem;color:#6b7280;">Current status</span>
                        <span class="pill ${isAvail ? 'available' : 'other'}">${escapeHtml(eq.availability_status)}</span>
                    </div>
                    <div class="spec-row"><span>QR asset code</span><strong>${escapeHtml(eq.qr_code)}</strong></div>
                    <div class="spec-row"><span>Model / specs</span><strong>${escapeHtml(eq.model || 'Standard')}</strong></div>
                    <div class="spec-row"><span>Serial number</span><strong>${escapeHtml(eq.serial_number)}</strong></div>
                    <div class="spec-row"><span>Category</span><strong>${escapeHtml(eq.category_name)}</strong></div>
                    <div class="spec-row"><span>Lab location</span><strong>${escapeHtml(eq.location_name)} (${escapeHtml(eq.room_number)})</strong></div>
                    <div class="spec-row"><span>Custodian / owner</span><strong>${escapeHtml(eq.owner_name || 'Faculty of Computing (FK)')}</strong></div>
                    <a href="${escapeHtml(ctaHref)}" class="btn-login">${escapeHtml(ctaLabel)}</a>
                `;
            })
            .catch(() => {
                bodyEl.innerHTML = '<p style="color:#b91c1c;font-size:0.86rem;">Error connecting to server.</p>';
            });
    </script>
</body>
</html>