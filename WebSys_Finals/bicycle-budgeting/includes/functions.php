
<?php
require_once __DIR__ . '/../config/app.php';

if (session_status() === PHP_SESSION_NONE) {
    $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off';
    if (!$isSecure && isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
        $isSecure = true;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params(0, '/', '', $isSecure, true);
    session_start();
}

function url($path = '')
{
    $path = ltrim($path, '/');
    return BASE_URL . ($path !== '' ? '/' . $path : '');
}

function h($value)
{
    return htmlspecialchars((string)(isset($value) ? $value : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money($amount)
{
    return '₱' . number_format((float)(isset($amount) ? $amount : 0), 2);
}

function ensure_build_part_payment_schema($pdo)
{
    $hasPaid = $pdo->query("SHOW COLUMNS FROM project_build_parts LIKE 'is_paid'")->fetch();
    $hasPaidAt = $pdo->query("SHOW COLUMNS FROM project_build_parts LIKE 'paid_at'")->fetch();
    $changes = array();

    if (!$hasPaid) $changes[] = 'ADD COLUMN is_paid TINYINT(1) NOT NULL DEFAULT 0 AFTER forced_incompatible';
    if (!$hasPaidAt) $changes[] = 'ADD COLUMN paid_at DATETIME NULL AFTER is_paid';

    if ($changes) {
        $pdo->exec('ALTER TABLE project_build_parts ' . implode(', ', $changes));
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS project_build_purchase_history (
        history_id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        project_id INT NOT NULL,
        event_type ENUM('paid','planned','completed','reopened') NOT NULL,
        component_label VARCHAR(100) NULL,
        product_title VARCHAR(255) NULL,
        brand VARCHAR(120) NULL,
        price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_build_purchase_history_project (project_id, history_id),
        KEY idx_build_purchase_history_user (user_id, history_id),
        CONSTRAINT fk_build_purchase_history_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_build_purchase_history_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $hasHistory = $pdo->query('SELECT history_id FROM project_build_purchase_history LIMIT 1')->fetch();
    if (!$hasHistory) {
        $pdo->exec("INSERT INTO project_build_purchase_history (user_id,project_id,event_type,component_label,product_title,brand,price,created_at)
            SELECT p.user_id,part.project_id,'paid',part.component_label,part.product_title,part.brand,part.price,COALESCE(part.paid_at,NOW())
            FROM project_build_parts part
            INNER JOIN projects p ON p.project_id=part.project_id
            WHERE part.is_paid=1");
    }
}

function logged_in()
{
    return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
}

function require_login()
{
    if (!logged_in()) {
        redirect('login.php');
    }
}

function current_user_role()
{
    $role = isset($_SESSION['user_role']) ? strtolower(trim((string)$_SESSION['user_role'])) : 'user';
    return in_array($role, array('admin', 'user'), true) ? $role : 'user';
}

function is_admin()
{
    return logged_in() && current_user_role() === 'admin';
}

function require_admin()
{
    require_login();

    if (!is_admin()) {
        set_flash('error', 'You do not have permission to access that page.');
        redirect('dashboard.php');
    }
}

function set_flash($type, $message)
{
    $_SESSION['flash_message'] = array(
        'type' => $type,
        'message' => $message
    );
}

function get_flash()
{
    if (!isset($_SESSION['flash_message'])) {
        return null;
    }

    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return $message;
}

function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        if (function_exists('random_bytes')) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } elseif (function_exists('openssl_random_pseudo_bytes')) {
            $strong = false;
            $bytes = openssl_random_pseudo_bytes(32, $strong);

            if ($bytes === false || !$strong) {
                throw new Exception('A secure random generator is unavailable.');
            }

            $_SESSION['csrf_token'] = bin2hex($bytes);
        } else {
            throw new Exception('A secure random generator is unavailable.');
        }
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token)
{
    return isset($_SESSION['csrf_token']) &&
        is_string($token) &&
        hash_equals($_SESSION['csrf_token'], $token);
}

function current_user_id()
{
    return (int)(isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 0);
}
