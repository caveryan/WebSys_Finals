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

function safe_http_url($value, $maxLength = null)
{
    $value = trim((string)$value);
    if ($value === '' || !filter_var($value, FILTER_VALIDATE_URL)) return null;

    $parts = parse_url($value);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) return null;
    if (!in_array(strtolower($parts['scheme']), array('http', 'https'), true)) return null;

    return $maxLength === null ? $value : substr($value, 0, (int)$maxLength);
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

    $pdo->exec("CREATE TABLE IF NOT EXISTS bicycle_budgeting_migrations (
        migration_key VARCHAR(100) PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $stmt = $pdo->prepare('SELECT migration_key FROM bicycle_budgeting_migrations WHERE migration_key=? LIMIT 1');
    $stmt->execute(array('seed_build_purchase_history_v1'));
    if (!$stmt->fetch()) {
        $hasHistory = $pdo->query('SELECT history_id FROM project_build_purchase_history LIMIT 1')->fetch();
        if (!$hasHistory) {
            $pdo->exec("INSERT INTO project_build_purchase_history (user_id,project_id,event_type,component_label,product_title,brand,price,created_at)
                SELECT p.user_id,part.project_id,'paid',part.component_label,part.product_title,part.brand,part.price,COALESCE(part.paid_at,NOW())
                FROM project_build_parts part
                INNER JOIN projects p ON p.project_id=part.project_id
                WHERE part.is_paid=1");
        }
        $stmt = $pdo->prepare('INSERT INTO bicycle_budgeting_migrations (migration_key) VALUES (?)');
        $stmt->execute(array('seed_build_purchase_history_v1'));
    }
}

function ensure_savings_budget_schema($pdo)
{
    $hasBudgetApplied = $pdo->query("SHOW COLUMNS FROM savings_records LIKE 'budget_applied'")->fetch();
    if (!$hasBudgetApplied) {
        $pdo->exec('ALTER TABLE savings_records ADD COLUMN budget_applied TINYINT(1) NOT NULL DEFAULT 0 AFTER notes');
    }

    if (!$pdo->query('SELECT saving_id FROM savings_records WHERE budget_applied=0 LIMIT 1')->fetch()) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->query('SELECT saving_id,user_id,project_id,amount FROM savings_records WHERE budget_applied=0 ORDER BY saving_id FOR UPDATE');
        $pendingRecords = $stmt->fetchAll();
        $budgetAdds = array();
        $recordIds = array();

        foreach ($pendingRecords as $record) {
            $recordIds[] = (int)$record['saving_id'];
            $projectId = (int)$record['project_id'];
            if ($projectId <= 0) continue;

            if (!isset($budgetAdds[$projectId])) {
                $budgetAdds[$projectId] = array('user_id' => (int)$record['user_id'], 'cents' => 0);
            }
            $budgetAdds[$projectId]['cents'] += (int)round((float)$record['amount'] * 100);
        }

        $addBudget = $pdo->prepare('UPDATE projects SET budget_amount=budget_amount+? WHERE project_id=? AND user_id=?');
        $touchPlan = $pdo->prepare('UPDATE builder_plans SET updated_at=CURRENT_TIMESTAMP WHERE project_id=?');
        foreach ($budgetAdds as $projectId => $addition) {
            $amount = number_format($addition['cents'] / 100, 2, '.', '');
            $addBudget->execute(array($amount, $projectId, $addition['user_id']));
            $touchPlan->execute(array($projectId));
        }

        $markApplied = $pdo->prepare('UPDATE savings_records SET budget_applied=1 WHERE saving_id=?');
        foreach ($recordIds as $recordId) {
            $markApplied->execute(array($recordId));
        }

        $pdo->commit();
    } catch (Exception $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function ensure_build_plan_history_schema($pdo)
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS build_plan_history (
        history_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        project_id INT NULL,
        source_record_id INT NULL,
        event_type ENUM('created','edited','budget_increased','budget_decreased','deleted') NOT NULL,
        plan_name VARCHAR(150) NOT NULL,
        description VARCHAR(500) NULL,
        amount DECIMAL(12,2) NULL,
        previous_budget DECIMAL(12,2) NULL,
        new_budget DECIMAL(12,2) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_build_plan_history_source (source_record_id),
        KEY idx_build_plan_history_user (user_id, history_id),
        KEY idx_build_plan_history_project (project_id, history_id),
        CONSTRAINT fk_build_plan_history_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_build_plan_history_project FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $hasHistoryLogged = $pdo->query("SHOW COLUMNS FROM savings_records LIKE 'history_logged'")->fetch();
    if (!$hasHistoryLogged) {
        $pdo->exec('ALTER TABLE savings_records ADD COLUMN history_logged TINYINT(1) NOT NULL DEFAULT 0 AFTER budget_applied');
    }

    // Import old savings as budget increases once, while keeping clear-history permanent.
    $pdo->beginTransaction();
    try {
        $rows = $pdo->query("SELECT s.saving_id,s.user_id,s.project_id,s.amount,s.saving_date,s.notes,p.project_name
            FROM savings_records s LEFT JOIN projects p ON p.project_id=s.project_id
            WHERE s.history_logged=0 ORDER BY s.saving_id FOR UPDATE")->fetchAll();
        $insert = $pdo->prepare('INSERT INTO build_plan_history (user_id,project_id,source_record_id,event_type,plan_name,description,amount,created_at) VALUES (?,?,?,\'budget_increased\',?,?,?,?)');
        $markLogged = $pdo->prepare('UPDATE savings_records SET history_logged=1 WHERE saving_id=?');
        foreach ($rows as $row) {
            if ((int)$row['project_id'] > 0) {
                $description = trim((string)$row['notes']);
                if ($description === '') $description = 'Previously recorded savings added to this build budget.';
                $insert->execute(array(
                    (int)$row['user_id'],
                    (int)$row['project_id'],
                    (int)$row['saving_id'],
                    $row['project_name'] ? $row['project_name'] : 'Deleted bicycle plan',
                    $description,
                    $row['amount'],
                    $row['saving_date'] . ' 00:00:00'
                ));
            }
            $markLogged->execute(array((int)$row['saving_id']));
        }
        $pdo->commit();
    } catch (Exception $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function record_build_plan_history($pdo, $userId, $projectId, $eventType, $planName, $description = null, $amount = null, $previousBudget = null, $newBudget = null)
{
    $stmt = $pdo->prepare('INSERT INTO build_plan_history (user_id,project_id,event_type,plan_name,description,amount,previous_budget,new_budget) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute(array(
        (int)$userId,
        $projectId ? (int)$projectId : null,
        $eventType,
        substr(trim((string)$planName), 0, 150),
        $description !== null ? substr(trim((string)$description), 0, 500) : null,
        $amount,
        $previousBudget,
        $newBudget
    ));
}

function logged_in()
{
    return isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;
}

function require_login($jsonResponse = false)
{
    if (!logged_in()) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array('success' => false, 'message' => 'Please log in again.'));
            exit;
        }
        redirect('login.php');
    }

    $pdo = require __DIR__ . '/../config/database.php';
    $stmt = $pdo->prepare('SELECT role, is_active FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute(array(current_user_id()));
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$account || (int)$account['is_active'] !== 1) {
        $_SESSION = array();
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();

        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(array('success' => false, 'message' => 'Please log in again.'));
            exit;
        }
        redirect('login.php');
    }

    $_SESSION['user_role'] = $account['role'];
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
