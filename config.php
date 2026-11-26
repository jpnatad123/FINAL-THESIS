<?php
if (($_COOKIE['campus_remember'] ?? '') === '1' || (
    ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['remember'] ?? '') === '1'
)) {
    $rememberDuration = 30 * 24 * 60 * 60;
    ini_set('session.gc_maxlifetime', (string)$rememberDuration);
    session_set_cookie_params([
        'lifetime' => $rememberDuration,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
session_start();

define('SITE_NAME', 'Campus Resource Exchange');
define('SCHOOL_NAME', "St. Cecilia's College · Cebu");
define('BASE_URL', ''); // Matches your folder name

$dataFile = __DIR__ . '/data.json'; // Updated path
if (!file_exists($dataFile)) {
    file_put_contents($dataFile, json_encode(['items' => [], 'users' => [], 'activity_log' => [], 'requests' => [], 'notifications' => []]));
}

function normalizeDataArrays(&$data) {
    $changed = false;
    if (!is_array($data)) $data = [];
    $data['items'] = $data['items'] ?? [];
    $data['users'] = $data['users'] ?? [];
    $data['activity_log'] = $data['activity_log'] ?? [];
    $data['requests'] = $data['requests'] ?? [];
    $data['notifications'] = $data['notifications'] ?? [];

    foreach ($data['items'] as &$item) {
        if (!isset($item['status']) || $item['status'] === '') { $item['status'] = 'active'; $changed = true; }
        if (!isset($item['price'])) { $item['price'] = ''; $changed = true; }
        if (!isset($item['description'])) { $item['description'] = ''; $changed = true; }
        if (!isset($item['quantity'])) { $item['quantity'] = '1'; $changed = true; }
        if (!isset($item['meetup_location'])) { $item['meetup_location'] = ''; $changed = true; }
    }
    unset($item);
    foreach ($data['users'] as &$user) {
        if (!isset($user['status']) || $user['status'] === '') { $user['status'] = 'active'; $changed = true; }
        if (!isset($user['role']) || $user['role'] === '') { $user['role'] = 'user'; $changed = true; }
        if (!isset($user['id_number'])) { $user['id_number'] = ''; $changed = true; }
        if (!isset($user['profile_image'])) { $user['profile_image'] = ''; $changed = true; }
    }
    unset($user);
    return $changed;
}

function loadData() {
    global $dataFile;
    $fp = @fopen($dataFile, 'c+');
    if (!$fp) {
        return ['items' => [], 'users' => [], 'activity_log' => [], 'requests' => [], 'notifications' => []];
    }
    try {
        flock($fp, LOCK_SH);
        rewind($fp);
        $contents = stream_get_contents($fp);
        flock($fp, LOCK_UN);

        $data = json_decode($contents ?: '', true);
        $changed = normalizeDataArrays($data);

        if ($changed) {
            flock($fp, LOCK_EX);
            rewind($fp);
            $contents2 = stream_get_contents($fp);
            $data2 = json_decode($contents2 ?: '', true);
            $changed2 = normalizeDataArrays($data2);
            $data = $data2;
            if ($changed2 || trim((string)$contents2) === '') {
                $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                rewind($fp);
                ftruncate($fp, 0);
                fwrite($fp, $json ?: json_encode(['items'=>[], 'users'=>[], 'activity_log'=>[], 'requests'=>[], 'notifications'=>[]]));
                fflush($fp);
            }
            flock($fp, LOCK_UN);
        }
        return $data;
    } finally {
        fclose($fp);
    }
}

function saveData($data) {
    global $dataFile;
    if (!isset($data['items'])) $data['items'] = [];
    if (!isset($data['users'])) $data['users'] = [];
    if (!isset($data['activity_log'])) $data['activity_log'] = [];
    if (!isset($data['requests'])) $data['requests'] = [];
    if (!isset($data['notifications'])) $data['notifications'] = [];
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $fp = @fopen($dataFile, 'c+');
    if (!$fp) {
        file_put_contents($dataFile, $json, LOCK_EX);
        return;
    }
    try {
        flock($fp, LOCK_EX);
        rewind($fp);
        ftruncate($fp, 0);
        fwrite($fp, $json ?: '{}');
        fflush($fp);
        flock($fp, LOCK_UN);
    } finally {
        fclose($fp);
    }
}

function isLoggedIn() {
    return isset($_SESSION['user']);
}

function currentUser() {
    return $_SESSION['user'] ?? null;
}

function isAdmin() {
    $user = currentUser();
    return $user && (($user['role'] ?? '') === 'admin') && (($user['status'] ?? 'active') === 'active');
}

function redirect($path) {
    header('Location: ' . BASE_URL . $path);
    exit;
}

function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function profileImageUrl($path) {
    return assetUrl($path);
}

function assetUrl($path) {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    return BASE_URL . '/' . ltrim($path, '/');
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf() {
    $token = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($token) || !is_string($sessionToken) || $token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(403);
        exit('Invalid or missing CSRF token. Please refresh the page and try again.');
    }
}

function logActivity($action, $details = '', $target = '') {
    $data = loadData();
    $actor = currentUser();
    $data['activity_log'][] = [
        'time' => date('Y-m-d H:i:s'),
        'actor' => $actor['email'] ?? 'system',
        'action' => $action,
        'target' => $target,
        'details' => $details,
    ];
    if (count($data['activity_log']) > 200) {
        $data['activity_log'] = array_slice($data['activity_log'], -200);
    }
    saveData($data);
}

function addNotification($userEmail, $message, $link = '', $type = 'info') {
    $userEmail = trim((string)$userEmail);
    if ($userEmail === '') return;
    $data = loadData();
    $emailLower = strtolower($userEmail);
    // Dedupe identical unread notifications to reduce noise
    foreach (array_slice(array_reverse($data['notifications']), 0, 30) as $n) {
        if (strtolower($n['user_email'] ?? '') === $emailLower && ($n['message'] ?? '') === $message && ($n['link'] ?? '') === $link && empty($n['is_read'])) {
            return;
        }
    }
    $data['notifications'][] = [
        'id' => time() . '-' . bin2hex(random_bytes(3)),
        'user_email' => $userEmail,
        'type' => $type,
        'message' => $message,
        'link' => $link,
        'is_read' => false,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    if (count($data['notifications']) > 300) {
        $data['notifications'] = array_slice($data['notifications'], -300);
    }
    saveData($data);
}

function completedExchangeCount($email, $data = null) {
    $email = strtolower(trim((string)$email));
    if ($email === '') return 0;
    if ($data === null) $data = loadData();
    $count = 0;
    foreach (($data['requests'] ?? []) as $r) {
        if (($r['status'] ?? '') !== 'completed') continue;
        if (strtolower($r['owner_email'] ?? '') === $email || strtolower($r['requester_email'] ?? '') === $email) $count++;
    }
    return $count;
}

function cleanText($value, $maxLen) {
    $v = trim((string)$value);
    if ($maxLen > 0 && mb_strlen($v) > $maxLen) {
        $v = mb_substr($v, 0, $maxLen);
    }
    return $v;
}

function unreadNotificationCount($userEmail) {
    $userEmail = strtolower(trim((string)$userEmail));
    if ($userEmail === '') return 0;
    $data = loadData();
    $count = 0;
    foreach (($data['notifications'] ?? []) as $n) {
        if (strtolower($n['user_email'] ?? '') === $userEmail && empty($n['is_read'])) {
            $count++;
        }
    }
    return $count;
}

function ensureAdminUser() {
    $data = loadData();
    foreach ($data['users'] as &$u) {
        if (($u['email'] ?? '') === 'admin@campus.test') {
            $changed = false;
            if (($u['role'] ?? '') !== 'admin') { $u['role'] = 'admin'; $changed = true; }
            if (($u['status'] ?? '') !== 'active') { $u['status'] = 'active'; $changed = true; }
            if (($u['id_number'] ?? '') === '') { $u['id_number'] = 'SCC-00-00000001'; $changed = true; }
            if (!isset($u['profile_image'])) { $u['profile_image'] = ''; $changed = true; }
            if ($changed) saveData($data);
            return;
        }
    }
    unset($u);
    $data['users'][] = [
        'name' => 'Administrator',
        'email' => 'admin@campus.test',
        'id_number' => 'SCC-00-00000001',
        'password' => '$2y$10$CBTOhICrw2abHYa2iKt//OP4BS1KAIrfwNazUvo937cQkdyRvwGpe',
        'role' => 'admin',
        'status' => 'active',
        'profile_image' => '',
    ];
    saveData($data);
}

ensureAdminUser();
