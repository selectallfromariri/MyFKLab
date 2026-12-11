<?php
/* =====================================================================
   MyFKLab - auth.php
   Session + role helpers. Every protected page starts with:

       require_once '../shared/includes/auth.php';

   SESSION CONTRACT (the login page in Module 1 must set exactly these):
       $_SESSION['user_id']   int     users.user_id
       $_SESSION['name']      string  users.name
       $_SESSION['role']      string  role.role_name, one of:
                                      'Student', 'Lab Technical Staff',
                                      'Lab Administrator', 'System Administrator'
   ===================================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

// Where to send people who are not logged in (Module 1 owner: confirm filename).
const LOGIN_PAGE = '../ManageLogin/login.php';

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: ' . LOGIN_PAGE);
        exit;
    }
}

/** Allow only the listed roles: require_role(['Lab Administrator']); */
function require_role(array $roles): void
{
    require_login();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        http_response_code(403);
        $pageTitle  = 'Access denied';
        $pageLayout = 'app';
        include __DIR__ . '/header.php';
        echo '<div class="card"><div class="empty">'
           . '<h3>You do not have access to this page</h3>'
           . '<p>Your role (' . e($_SESSION['role'] ?? 'unknown') . ') cannot open it.</p>'
           . '</div></div>';
        include __DIR__ . '/footer.php';
        exit;
    }
}

function current_role(): string
{
    return $_SESSION['role'] ?? '';
}

/* ---------- Flash messages (shown once by header.php) ----------
   set_flash('success', 'Venue added.');  header('Location: venuelist.php'); exit;
   Types: success, error, warning, info                                    */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}
