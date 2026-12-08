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

$dataFile = __DIR__ . '/data.json';
if (!file_exists($dataFile)) {
    file_put_contents($dataFile, json_encode(['items' => [], 'users' => [], 'activity_log' => [], 'requests' => [], 'notifications' => []]));
}

function emptyDataStructure() {
    return ['items' => [], 'users' => [], 'activity_log' => [], 'requests' => [], 'notifications' => []];
}

function normalizeDataArrays(&$data) {
    $changed = false;
    if (!is_array($data)) {
        $data = [];
        $changed = true;
    }
    foreach (['items', 'users', 'activity_log', 'requests', 'notifications'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key])) {
            $data[$key] = [];
            $changed = true;
        }
    }

    foreach ($data['items'] as &$item) {
        if (!isset($item['status']) || $item['status'] === '') { $item['status'] = 'active'; $changed = true; }
        if (!isset($item['price'])) { $item['price'] = ''; $changed = true; }
        if (!isset($item['description'])) { $item['description'] = ''; $changed = true; }
        if (!isset($item['quantity']) || (int)$item['quantity'] < 1) { $item['quantity'] = '1'; $changed = true; }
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
        return emptyDataStructure();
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
                fwrite($fp, $json ?: json_encode(emptyDataStructure()));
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
    normalizeDataArrays($data);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $fp = @fopen($dataFile, 'c+');
    if (!$fp) {
        file_put_contents($dataFile, $json ?: '{}', LOCK_EX);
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

/**
 * Perform an atomic read-modify-write under an exclusive lock.
 * Return ['save' => bool, 'result' => mixed] or any non-array value (which saves by default).
 */
function mutateData(callable $mutator) {
    global $dataFile;
    $fp = @fopen($dataFile, 'c+');
    if (!$fp) {
        return null;
    }
    try {
        flock($fp, LOCK_EX);
        rewind($fp);
        $contents = stream_get_contents($fp);
        $data = json_decode($contents ?: '', true);
        normalizeDataArrays($data);

        $outcome = $mutator($data);
        $shouldSave = true;
        $result = $outcome;
        if (is_array($outcome) && array_key_exists('__save', $outcome)) {
            $shouldSave = (bool)$outcome['__save'];
            $result = $outcome['result'] ?? null;
        }

        if ($shouldSave) {
            normalizeDataArrays($data);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, $json ?: '{}');
            fflush($fp);
        }
        flock($fp, LOCK_UN);
        return $result;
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

function isSafeRedirectPath($path) {
    $path = trim((string)$path);
    return $path !== '' && preg_match('#^/[^/\r\n]#', $path) === 1;
}

function generateUniqueId() {
    return time() . '-' . bin2hex(random_bytes(3));
}

function validatePassword($password) {
    if (!is_string($password) || mb_strlen($password, 'UTF-8') < 8 || !preg_match('/\d/', $password)) {
        return 'Password must be at least 8 characters long and include a number.';
    }
    if (strlen($password) > 128) {
        return 'Password must be 128 characters or fewer.';
    }
    return null;
}

function validateAndSaveImageUpload($file, $subdir, $prefix, $maxBytes, $errorLabel = 'Image') {
    if (!$file || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['__error' => 'Could not upload the ' . strtolower($errorLabel) . '. Please try again.'];
    }
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return ['__error' => 'Invalid uploaded file.'];
    }
    if (($file['size'] ?? 0) > $maxBytes) {
        $mb = (int)round($maxBytes / (1024 * 1024));
        return ['__error' => $errorLabel . ' must be ' . $mb . ' MB or smaller.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        return ['__error' => $errorLabel . ' must be JPG, PNG, GIF, or WEBP.'];
    }
    $cleanSubdir = trim($subdir, '/');
    $uploadDir = __DIR__ . '/' . $cleanSubdir;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }
    $filename = $prefix . '-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
        return ['__error' => 'Failed to save the ' . strtolower($errorLabel) . '.'];
    }
    return $cleanSubdir . '/' . $filename;
}

function deleteLocalUpload($relativePath, $allowedPrefix) {
    $relativePath = (string)$relativePath;
    $allowedPrefix = trim($allowedPrefix, '/') . '/';
    if ($relativePath === '' || strpos($relativePath, $allowedPrefix) !== 0) {
        return;
    }
    $root = realpath(__DIR__ . '/' . rtrim($allowedPrefix, '/'));
    $full = realpath(__DIR__ . '/' . $relativePath);
    if ($root && $full && strpos($full, $root . DIRECTORY_SEPARATOR) === 0 && is_file($full)) {
        @unlink($full);
    }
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

function appendActivityToData(&$data, $action, $details = '', $target = '') {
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
}

function logActivity($action, $details = '', $target = '') {
    mutateData(function (&$data) use ($action, $details, $target) {
        appendActivityToData($data, $action, $details, $target);
    });
}

function appendNotificationToData(&$data, $userEmail, $message, $link = '', $type = 'info') {
    $userEmail = trim((string)$userEmail);
    if ($userEmail === '') return;
    $emailLower = strtolower($userEmail);
    foreach (array_slice(array_reverse($data['notifications']), 0, 30) as $n) {
        if (strtolower($n['user_email'] ?? '') === $emailLower && ($n['message'] ?? '') === $message && ($n['link'] ?? '') === $link && empty($n['is_read'])) {
            return;
        }
    }
    $data['notifications'][] = [
        'id' => generateUniqueId(),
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
}

function addNotification($userEmail, $message, $link = '', $type = 'info') {
    $userEmail = trim((string)$userEmail);
    if ($userEmail === '') return;
    mutateData(function (&$data) use ($userEmail, $message, $link, $type) {
        appendNotificationToData($data, $userEmail, $message, $link, $type);
    });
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
    if ($maxLen > 0 && mb_strlen($v, 'UTF-8') > $maxLen) {
        $v = mb_substr($v, 0, $maxLen, 'UTF-8');
    }
    return $v;
}

function unreadNotificationCount($userEmail, $data = null) {
    $userEmail = strtolower(trim((string)$userEmail));
    if ($userEmail === '') return 0;
    if ($data === null) $data = loadData();
    $count = 0;
    foreach (($data['notifications'] ?? []) as $n) {
        if (strtolower($n['user_email'] ?? '') === $userEmail && empty($n['is_read'])) {
            $count++;
        }
    }
    return $count;
}

function ensureAdminUser(&$data = null) {
    $bootstrap = function (&$d) {
        foreach ($d['users'] as &$u) {
            if (($u['email'] ?? '') === 'admin@campus.test') {
                $changed = false;
                if (($u['role'] ?? '') !== 'admin') { $u['role'] = 'admin'; $changed = true; }
                if (($u['status'] ?? '') !== 'active') { $u['status'] = 'active'; $changed = true; }
                if (($u['id_number'] ?? '') === '') { $u['id_number'] = 'SCC-00-00000001'; $changed = true; }
                if (!isset($u['profile_image'])) { $u['profile_image'] = ''; $changed = true; }
                return $changed;
            }
        }
        unset($u);
        $d['users'][] = [
            'name' => 'Administrator',
            'email' => 'admin@campus.test',
            'id_number' => 'SCC-00-00000001',
            'password' => '$2y$10$CBTOhICrw2abHYa2iKt//OP4BS1KAIrfwNazUvo937cQkdyRvwGpe',
            'role' => 'admin',
            'status' => 'active',
            'profile_image' => '',
        ];
        return true;
    };

    if ($data !== null) {
        return $bootstrap($data);
    }

    $d = loadData();
    $foundValid = false;
    foreach ($d['users'] as $u) {
        if (($u['email'] ?? '') === 'admin@campus.test'
            && ($u['role'] ?? '') === 'admin'
            && ($u['status'] ?? '') === 'active'
            && ($u['id_number'] ?? '') !== ''
            && array_key_exists('profile_image', $u)) {
            $foundValid = true;
            break;
        }
    }
    if (!$foundValid) {
        mutateData(function (&$mut) use ($bootstrap) {
            $changed = $bootstrap($mut);
            return ['__save' => $changed, 'result' => $changed];
        });
    }
}

function syncSessionUser() {
    if (!isLoggedIn()) return;
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'login.php' && isset($_GET['logout'])) return;
    $email = strtolower($_SESSION['user']['email'] ?? '');
    if ($email === '') {
        $_SESSION = [];
        return;
    }
    $data = loadData();
    foreach ($data['users'] ?? [] as $u) {
        if (strtolower($u['email'] ?? '') === $email) {
            if (($u['status'] ?? 'active') !== 'active') {
                setcookie('campus_remember', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
                $_SESSION = [];
                session_destroy();
                redirect('/signin.php?error=Your+account+is+no+longer+active');
            }
            $_SESSION['user']['name'] = $u['name'] ?? '';
            $_SESSION['user']['email'] = $u['email'] ?? '';
            $_SESSION['user']['role'] = $u['role'] ?? 'user';
            $_SESSION['user']['status'] = $u['status'] ?? 'active';
            $_SESSION['user']['profile_image'] = $u['profile_image'] ?? '';
            return;
        }
    }
    $_SESSION = [];
    session_destroy();
    redirect('/signin.php?error=Account+not+found');
}

ensureAdminUser();
syncSessionUser();
