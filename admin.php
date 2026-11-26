<?php
require_once __DIR__ . '/config.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('/signin.php?error=Admin+access+required');
}

$data = loadData();
$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_item') {
        $id = (string)($_POST['id'] ?? '');
        $before = count($data['items'] ?? []);
        $deletedTitle = '';
        foreach (($data['items'] ?? []) as $it) {
            if ((string)($it['id'] ?? '') === $id) { $deletedTitle = $it['title'] ?? ''; break; }
        }
        $data['items'] = array_values(array_filter($data['items'] ?? [], function ($item) use ($id) {
            return (string)($item['id'] ?? '') !== $id;
        }));
        if (count($data['items']) < $before) {
            saveData($data);
            logActivity('listing_deleted', 'Deleted listing: ' . $deletedTitle, $id);
            redirect('/admin.php?msg=deleted');
        }
        $error = 'Listing not found.';
    }

    if ($action === 'toggle_item_status') {
        $id = (string)($_POST['id'] ?? '');
        foreach ($data['items'] as &$item) {
            if ((string)($item['id'] ?? '') === $id) {
                $current = $item['status'] ?? 'active';
                $item['status'] = ($current === 'active') ? 'hidden' : 'active';
                saveData($data);
                logActivity('listing_status_changed', 'Set listing status to ' . $item['status'] . ': ' . ($item['title'] ?? ''), $id);
                redirect('/admin.php?msg=status');
            }
        }
        unset($item);
        $error = 'Listing not found.';
    }

    if ($action === 'update_item') {
        $id = (string)($_POST['id'] ?? '');
        foreach ($data['items'] as &$item) {
            if ((string)($item['id'] ?? '') === $id) {
                $allowedTypes = ['Free', 'Donate', 'Reuse', 'Swap', 'Sell'];
                $type = $_POST['type'] ?? ($item['type'] ?? 'Free');
                if (!in_array($type, $allowedTypes, true)) $type = 'Free';
                $item['title'] = trim($_POST['title'] ?? $item['title'] ?? '');
                $item['type'] = $type;
                $item['category'] = trim($_POST['category'] ?? $item['category'] ?? '');
                $item['condition'] = trim($_POST['condition'] ?? $item['condition'] ?? 'Good condition');
                $item['description'] = trim($_POST['description'] ?? ($item['description'] ?? ''));
                $qty = trim($_POST['quantity'] ?? ($item['quantity'] ?? '1'));
                $item['quantity'] = (preg_match('/^\d{1,3}$/', $qty) && (int)$qty >= 1) ? $qty : '1';
                $item['meetup_location'] = trim($_POST['meetup_location'] ?? ($item['meetup_location'] ?? ''));
                $price = trim($_POST['price'] ?? ($item['price'] ?? ''));
                $item['price'] = ($type === 'Sell') ? $price : '';
                $image = trim($_POST['image'] ?? '');
                if ($image !== '' && (filter_var($image, FILTER_VALIDATE_URL) || strpos($image, 'uploads/') === 0)) {
                    $item['image'] = $image;
                }
                $status = $_POST['status'] ?? ($item['status'] ?? 'active');
                $allowedStatuses = ['active','hidden','reserved','claimed','sold','completed'];
                $item['status'] = in_array($status, $allowedStatuses, true) ? $status : 'active';
                saveData($data);
                logActivity('listing_updated', 'Updated listing: ' . ($item['title'] ?? ''), $id);
                redirect('/admin.php?msg=updated');
            }
        }
        unset($item);
        $error = 'Listing not found.';
    }

    if ($action === 'toggle_user_role') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $me = currentUser();
        if ($email === strtolower($me['email'] ?? '')) {
            $error = 'You cannot change your own role.';
        } else {
            foreach ($data['users'] as &$user) {
                if (strtolower($user['email'] ?? '') === $email) {
                    $user['role'] = (($user['role'] ?? 'user') === 'admin') ? 'user' : 'admin';
                    saveData($data);
                    logActivity('user_role_changed', 'Set role to ' . $user['role'] . ' for ' . $email, $email);
                    redirect('/admin.php?msg=userrole');
                }
            }
            unset($user);
            $error = 'User not found.';
        }
    }

    if ($action === 'set_user_status') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $newStatus = $_POST['status'] ?? '';
        $me = currentUser();
        if (!in_array($newStatus, ['active', 'inactive'], true)) {
            $error = 'Invalid status.';
        } elseif ($email === strtolower($me['email'] ?? '')) {
            $error = 'You cannot change your own account status.';
        } else {
            foreach ($data['users'] as &$user) {
                if (strtolower($user['email'] ?? '') === $email) {
                    $oldStatus = $user['status'] ?? 'active';
                    $user['status'] = $newStatus;
                    saveData($data);
                    if ($oldStatus === 'pending' && $newStatus === 'active') {
                        logActivity('user_approved', 'Approved registration for ' . $email, $email);
                        redirect('/admin.php?msg=approved');
                    }
                    if ($oldStatus === 'pending' && $newStatus === 'inactive') {
                        logActivity('user_rejected', 'Rejected registration for ' . $email, $email);
                        redirect('/admin.php?msg=rejected');
                    }
                    logActivity('user_status_changed', 'Set user status to ' . $newStatus . ' for ' . $email, $email);
                    redirect('/admin.php?msg=userstatus');
                }
            }
            unset($user);
            $error = 'User not found.';
        }
    }
}

$messages = [
    'deleted' => 'Listing deleted successfully.',
    'status' => 'Listing visibility updated.',
    'updated' => 'Listing updated successfully.',
    'userrole' => 'User role updated.',
    'userstatus' => 'User status updated.',
    'approved' => 'User registration approved.',
    'rejected' => 'User registration rejected.',
];
if (isset($_GET['msg'], $messages[$_GET['msg']])) {
    $message = $messages[$_GET['msg']];
}

$items = $data['items'] ?? [];
$users = $data['users'] ?? [];
$logs = array_reverse($data['activity_log'] ?? []);
$logs = array_slice($logs, 0, 20);

$q = strtolower(trim($_GET['q'] ?? ''));
$filterType = strtolower(trim($_GET['type'] ?? 'all'));
$filterStatus = strtolower(trim($_GET['status'] ?? 'all'));
$period = (string)($_GET['period'] ?? '14');
if (!in_array($period, ['7', '14', '30'], true)) $period = '14';

$filteredItems = array_values(array_filter($items, function ($item) use ($q, $filterType, $filterStatus) {
    $type = strtolower($item['type'] ?? '');
    $status = strtolower($item['status'] ?? 'active');
    $hay = strtolower(($item['title'] ?? '') . ' ' . ($item['category'] ?? '') . ' ' . ($item['condition'] ?? '') . ' ' . ($item['description'] ?? '') . ' ' . ($item['meetup_location'] ?? '') . ' ' . ($item['owner'] ?? '') . ' ' . ($item['price'] ?? ''));
    if ($q !== '' && strpos($hay, $q) === false) return false;
    if ($filterType !== 'all' && $type !== $filterType) return false;
    if ($filterStatus !== 'all' && $status !== $filterStatus) return false;
    return true;
}));
$filteredUsers = array_values(array_filter($users, function ($user) use ($q) {
    if ($q === '') return true;
    $hay = strtolower(($user['name'] ?? '') . ' ' . ($user['id_number'] ?? '') . ' ' . ($user['email'] ?? ''));
    return strpos($hay, $q) !== false;
}));

$editId = (string)($_GET['edit'] ?? '');
$editItem = null;
if ($editId !== '') {
    foreach ($items as $it) {
        if ((string)($it['id'] ?? '') === $editId) { $editItem = $it; break; }
    }
}

$typeCounts = ['Free' => 0, 'Donate' => 0, 'Reuse' => 0, 'Swap' => 0, 'Sell' => 0];
$activeCount = 0; $hiddenCount = 0; $reservedCount = 0; $completedCount = 0;
foreach ($items as $item) {
    $type = $item['type'] ?? '';
    if (isset($typeCounts[$type])) $typeCounts[$type]++;
    $st = $item['status'] ?? 'active';
    if ($st === 'active') $activeCount++;
    elseif ($st === 'hidden') $hiddenCount++;
    elseif ($st === 'reserved') $reservedCount++;
    elseif (in_array($st, ['claimed','sold','completed'], true)) $completedCount++;
}
$requests = $data['requests'] ?? [];
$pendingRequests = count(array_filter($requests, fn($r) => ($r['status'] ?? 'pending') === 'pending'));
$requestStatusCounts = ['pending' => 0, 'accepted' => 0, 'declined' => 0, 'cancelled' => 0, 'completed' => 0];
foreach ($requests as $r) {
    $rs = $r['status'] ?? 'pending';
    if (!isset($requestStatusCounts[$rs])) $requestStatusCounts[$rs] = 0;
    $requestStatusCounts[$rs]++;
}

$pendingUsers = 0; $activeUsers = 0; $inactiveUsers = 0;
foreach ($users as $user) {
    $ust = $user['status'] ?? 'active';
    if ($ust === 'pending') $pendingUsers++;
    elseif ($ust === 'inactive') $inactiveUsers++;
    else $activeUsers++;
}

$categoryCounts = [];
foreach ($items as $item) {
    $category = trim((string)($item['category'] ?? ''));
    if ($category !== '') {
        $categoryCounts[$category] = ($categoryCounts[$category] ?? 0) + 1;
    }
}
arsort($categoryCounts, SORT_NUMERIC);

$today = new DateTimeImmutable('today');
$chartStart = $today->modify('-' . ((int)$period - 1) . ' days');
$requestCountsByDate = [];
foreach ($requests as $request) {
    $createdAt = strtotime((string)($request['created_at'] ?? ''));
    if ($createdAt === false) continue;
    $dateKey = date('Y-m-d', $createdAt);
    if ($dateKey < $chartStart->format('Y-m-d') || $dateKey > $today->format('Y-m-d')) continue;
    $requestCountsByDate[$dateKey] = ($requestCountsByDate[$dateKey] ?? 0) + 1;
}
$chartDays = [];
for ($dayOffset = (int)$period - 1; $dayOffset >= 0; $dayOffset--) {
    $day = $today->modify('-' . $dayOffset . ' days');
    $dateKey = $day->format('Y-m-d');
    $chartDays[] = [
        'date' => $dateKey,
        'label' => $day->format('D'),
        'day' => $day->format('j'),
        'count' => $requestCountsByDate[$dateKey] ?? 0,
    ];
}
$maxDailyRequests = max(1, max(array_column($chartDays, 'count')));
$dateRangeLabel = $chartStart->format('M j') . ' – ' . $today->format('M j');

$approvalActivityByEmail = [];
foreach (array_reverse($data['activity_log'] ?? []) as $log) {
    if (!in_array($log['action'] ?? '', ['user_registration_pending', 'user_approved', 'user_rejected'], true)) continue;
    $targetEmail = strtolower(trim((string)($log['target'] ?? '')));
    if ($targetEmail !== '' && !isset($approvalActivityByEmail[$targetEmail])) {
        $approvalActivityByEmail[$targetEmail] = $log['time'] ?? '';
    }
}
$recentUsers = array_slice(array_reverse($users), 0, 5);
$recentExchanges = array_slice(array_reverse($requests), 0, 5);
$adminUser = currentUser();
$adminName = trim((string)($adminUser['name'] ?? '')) ?: 'Administrator';
$adminInitials = mb_strtoupper(mb_substr($adminName, 0, 1, 'UTF-8'), 'UTF-8');

if (($_GET['download'] ?? '') === 'report') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="campus-resource-exchange-report-' . date('Ymd') . '.csv"');
    $csv = fopen('php://output', 'wb');
    if ($csv === false) {
        http_response_code(500);
        exit('Unable to generate the report.');
    }
    fputcsv($csv, ['Campus Resource Exchange report']);
    fputcsv($csv, ['Generated', date('Y-m-d H:i:s')]);
    fputcsv($csv, ['Period', $dateRangeLabel]);
    fputcsv($csv, []);
    fputcsv($csv, ['Metric', 'Count']);
    fputcsv($csv, ['Total listings', count($items)]);
    fputcsv($csv, ['Active listings', $activeCount]);
    fputcsv($csv, ['Total users', count($users)]);
    fputcsv($csv, ['Pending approvals', $pendingUsers]);
    fputcsv($csv, ['Total exchanges', count($requests)]);
    fputcsv($csv, ['Pending exchanges', $pendingRequests]);
    fputcsv($csv, []);
    fputcsv($csv, ['Date', 'New exchanges']);
    foreach ($chartDays as $day) {
        fputcsv($csv, [$day['date'], $day['count']]);
    }
    fputcsv($csv, []);
    fputcsv($csv, ['Category', 'Listings']);
    foreach ($categoryCounts as $category => $count) {
        $categoryCsv = preg_match('/^[\s]*[=+\-@]/u', (string)$category) ? "'" . $category : $category;
        fputcsv($csv, [$categoryCsv, $count]);
    }
    fclose($csv);
    exit;
}

$pageTitle = 'Admin Dashboard';
$adminDashboardLayout = true;
include __DIR__ . '/header.php';
?>

<div class="admin-frame">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="<?= BASE_URL ?>/admin.php#overview">
      <span class="admin-brand-mark" aria-hidden="true">♻</span>
      <span><strong>Campus Exchange</strong><small>St. Cecilia's · Cebu</small></span>
    </a>

    <nav class="admin-sidebar-nav" aria-label="Admin dashboard">
      <a class="admin-nav-link is-active" href="#overview" aria-current="page">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="5" rx="2"/><rect x="13" y="10" width="8" height="11" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/></svg>
        <span>Dashboard</span>
      </a>
      <a class="admin-nav-link" href="#users">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <span>User Approvals</span>
        <?php if ($pendingUsers > 0): ?><span class="admin-nav-count"><?= $pendingUsers ?></span><?php endif; ?>
      </a>
      <a class="admin-nav-link" href="#listings">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>
        <span>Resource Listings</span>
      </a>
      <a class="admin-nav-link" href="#requests">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h13l-3-3M20 7l-3 3M17 17H4l3 3M4 17l3-3"/><path d="M5 7h2m10 10h2"/></svg>
        <span>Exchanges</span>
      </a>
      <a class="admin-nav-link" href="#categories">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z"/></svg>
        <span>Categories</span>
      </a>
      <a class="admin-nav-link" href="#reports">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V10m8 10V4m8 16v-7"/></svg>
        <span>Reports</span>
      </a>
    </nav>

    <div class="admin-sidebar-bottom">
      <div class="admin-portal-card">
        <span class="admin-portal-icon" aria-hidden="true">✓</span>
        <strong>Admin Portal</strong>
        <p><?= $pendingUsers ?> account<?= $pendingUsers === 1 ? '' : 's' ?> waiting for review.</p>
        <a href="#users" class="admin-review-button">Review pending users</a>
      </div>
      <a class="admin-nav-link admin-logout" href="<?= BASE_URL ?>/login.php?logout=1">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5m5 5H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
        <span>Log Out</span>
      </a>
    </div>
  </aside>

  <div class="admin-main">
    <div class="admin-topbar">
      <form class="admin-search" method="get" action="<?= BASE_URL ?>/admin.php#listings" role="search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search students, ID numbers, or items..." aria-label="Search students, ID numbers, or items">
        <input type="hidden" name="period" value="<?= e($period) ?>">
      </form>

      <div class="admin-topbar-actions">
        <a class="admin-bell" href="#users" aria-label="<?= $pendingUsers ?> pending user approvals">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
          <?php if ($pendingUsers > 0): ?><span class="admin-bell-badge"><?= $pendingUsers ?></span><?php endif; ?>
        </a>
        <?php $adminAvatar = profileImageUrl($adminUser['profile_image'] ?? ''); ?>
        <?php if ($adminAvatar !== ''): ?>
          <img class="admin-account-avatar" src="<?= e($adminAvatar) ?>" alt="" referrerpolicy="no-referrer">
        <?php else: ?>
          <span class="admin-account-avatar admin-account-initials" aria-hidden="true"><?= e($adminInitials) ?></span>
        <?php endif; ?>
        <span class="admin-account-name"><?= e($adminName) ?><small>Administrator</small></span>
      </div>
    </div>

    <div class="admin-content">
      <?php if ($message): ?>
        <div class="alert alert-success admin-feedback" role="status"><?= e($message) ?></div>
      <?php endif; ?>
      <?php if ($error): ?>
        <div class="alert admin-feedback" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <section id="overview" class="admin-overview">
        <div class="admin-heading-row">
          <div>
            <p class="admin-eyebrow">ST. CECILIA'S COLLEGE · CEBU</p>
            <h1>Admin Overview</h1>
            <p class="admin-subtitle">A clear view of your campus resource exchange.</p>
          </div>
          <div class="admin-heading-actions">
            <form class="admin-period-form" method="get" action="<?= BASE_URL ?>/admin.php#overview">
              <label for="admin-period">Period: <strong><?= e($dateRangeLabel) ?></strong></label>
              <div class="admin-period-controls">
                <select id="admin-period" name="period" aria-label="Analytics date range">
                  <?php foreach (['7' => 'Last 7 days', '14' => 'Last 14 days', '30' => 'Last 30 days'] as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $period === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="admin-period-apply">Apply</button>
              </div>
            </form>
            <a class="admin-download-button" href="<?= BASE_URL ?>/admin.php?<?= e(http_build_query(['download' => 'report', 'period' => $period])) ?>">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M5 17v3h14v-3"/></svg>
              <span>Download report</span>
            </a>
          </div>
        </div>

        <div class="admin-kpis">
          <article class="admin-kpi">
            <span class="admin-kpi-icon" aria-hidden="true">▧</span>
            <span class="admin-kpi-label">Total listings</span>
            <strong><?= count($items) ?></strong>
            <small><?= $activeCount ?> currently active</small>
          </article>
          <article class="admin-kpi">
            <span class="admin-kpi-icon admin-kpi-amber" aria-hidden="true">◎</span>
            <span class="admin-kpi-label">Pending approvals</span>
            <strong><?= $pendingUsers ?></strong>
            <small>Student accounts to review</small>
          </article>
          <article class="admin-kpi">
            <span class="admin-kpi-icon" aria-hidden="true">⇄</span>
            <span class="admin-kpi-label">Total exchanges</span>
            <strong><?= count($requests) ?></strong>
            <small><?= $pendingRequests ?> awaiting a response</small>
          </article>
          <article class="admin-kpi">
            <span class="admin-kpi-icon" aria-hidden="true">♧</span>
            <span class="admin-kpi-label">Community members</span>
            <strong><?= count($users) ?></strong>
            <small><?= $activeUsers ?> active accounts</small>
          </article>
        </div>

        <section class="admin-dashboard-card admin-chart-card" id="reports">
          <div class="admin-card-heading">
            <div>
              <h2>Exchange activity</h2>
              <p>New requests received during the selected period.</p>
            </div>
            <span class="admin-chart-total"><?= array_sum(array_column($chartDays, 'count')) ?> <small>requests</small></span>
          </div>
          <div class="admin-chart" role="img" aria-label="Daily exchange request count from <?= e($chartStart->format('M j')) ?> to <?= e($today->format('M j')) ?>">
            <?php foreach ($chartDays as $day): ?>
              <?php $barHeight = max(8, (int)round(($day['count'] / $maxDailyRequests) * 68)); $isToday = $day['date'] === $today->format('Y-m-d'); ?>
              <div class="admin-chart-column<?= $isToday ? ' is-today' : '' ?>" style="--bar-height: <?= $barHeight ?>%" title="<?= e(date('M j', strtotime($day['date']))) ?>: <?= (int)$day['count'] ?> requests">
                <div class="admin-chart-track">
                  <?php if ($isToday): ?><span class="admin-chart-tooltip"><?= (int)$day['count'] ?></span><?php endif; ?>
                  <span class="admin-chart-bar"></span>
                </div>
                <span class="admin-chart-day"><?= e($day['label']) ?></span>
                <span class="admin-chart-date"><?= e($day['day']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="admin-chart-legend"><span></span>Requests per day</div>
        </section>
      </section>

      <section class="admin-dashboard-card admin-category-card" id="categories">
        <div class="admin-card-heading">
          <div><h2>Resource categories</h2><p>Listings grouped by the categories used by your community.</p></div>
          <a class="admin-text-link" href="#listings">View listings <span aria-hidden="true">›</span></a>
        </div>
        <?php if (empty($categoryCounts)): ?>
          <p class="admin-empty-note">Categories will appear here as resources are listed.</p>
        <?php else: ?>
          <div class="admin-category-list">
            <?php foreach (array_slice($categoryCounts, 0, 6, true) as $category => $count): ?>
              <a class="admin-category-chip" href="<?= BASE_URL ?>/admin.php?q=<?= urlencode($category) ?>#listings">
                <span><?= e($category) ?></span><strong><?= (int)$count ?></strong>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="admin-type-summary">
          <?php foreach ($typeCounts as $typeName => $count): ?>
            <span><?= e($typeName) ?><strong><?= (int)$count ?></strong></span>
          <?php endforeach; ?>
        </div>
      </section>

      <div class="admin-recent-grid">
        <div class="admin-recent-main">
          <section class="admin-dashboard-card admin-recent-card">
            <div class="admin-card-heading">
              <div><h2>Recent User Approvals</h2><p>Recently registered members and their review status.</p></div>
              <a class="admin-text-link" href="#users">Show all <span aria-hidden="true">›</span></a>
            </div>
            <?php if (empty($recentUsers)): ?>
              <p class="admin-empty-note">No user accounts to review yet.</p>
            <?php else: ?>
              <div class="admin-activity-list">
                <?php foreach ($recentUsers as $recentUser): ?>
                  <?php
                    $recentEmail = (string)($recentUser['email'] ?? '');
                    $recentStatus = $recentUser['status'] ?? 'active';
                    $recentName = trim((string)($recentUser['name'] ?? 'Community member')) ?: 'Community member';
                    $recentInitial = mb_strtoupper(mb_substr($recentName, 0, 1, 'UTF-8'), 'UTF-8');
                    $activityTime = $approvalActivityByEmail[strtolower($recentEmail)] ?? '';
                    $activityTimestamp = $activityTime !== '' ? strtotime((string)$activityTime) : false;
                    $activityLabel = $activityTimestamp !== false ? date('M j, g:i A', $activityTimestamp) : 'Date not recorded';
                    $recentStatusLabel = $recentStatus === 'active' ? 'Approved' : ($recentStatus === 'pending' ? 'Pending' : 'Inactive');
                    $recentStatusClass = $recentStatus === 'active' ? 'approved' : ($recentStatus === 'pending' ? 'pending' : 'inactive');
                    $isRecentSelf = strtolower($recentEmail) === strtolower($adminUser['email'] ?? '');
                  ?>
                  <article class="admin-activity-row">
                    <?php $recentAvatar = profileImageUrl($recentUser['profile_image'] ?? ''); ?>
                    <?php if ($recentAvatar !== ''): ?>
                      <img class="admin-row-avatar" src="<?= e($recentAvatar) ?>" alt="" referrerpolicy="no-referrer">
                    <?php else: ?>
                      <span class="admin-row-avatar admin-row-initials" aria-hidden="true"><?= e($recentInitial) ?></span>
                    <?php endif; ?>
                    <div class="admin-row-person">
                      <strong><?= e($recentName) ?></strong>
                      <small><?= e($recentUser['id_number'] ?? 'School ID not recorded') ?></small>
                    </div>
                    <span class="admin-status-pill status-<?= e($recentStatusClass) ?>"><?= e($recentStatusLabel) ?></span>
                    <time class="admin-row-time"><?= e($activityLabel) ?></time>
                    <details class="admin-action-menu">
                      <summary aria-label="Actions for <?= e($recentName) ?>"><span aria-hidden="true">⋮</span></summary>
                      <div class="admin-action-popover">
                        <?php if (!$isRecentSelf && $recentStatus === 'pending'): ?>
                          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_user_status"><input type="hidden" name="email" value="<?= e($recentEmail) ?>"><input type="hidden" name="status" value="active"><button type="submit">Approve account</button></form>
                          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_user_status"><input type="hidden" name="email" value="<?= e($recentEmail) ?>"><input type="hidden" name="status" value="inactive"><button type="submit">Reject account</button></form>
                        <?php elseif (!$isRecentSelf && $recentStatus === 'active'): ?>
                          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_user_status"><input type="hidden" name="email" value="<?= e($recentEmail) ?>"><input type="hidden" name="status" value="inactive"><button type="submit">Deactivate account</button></form>
                        <?php elseif (!$isRecentSelf): ?>
                          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="set_user_status"><input type="hidden" name="email" value="<?= e($recentEmail) ?>"><input type="hidden" name="status" value="active"><button type="submit">Activate account</button></form>
                        <?php else: ?>
                          <span>Current account</span>
                        <?php endif; ?>
                      </div>
                    </details>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>

          <section class="admin-dashboard-card admin-recent-card">
            <div class="admin-card-heading">
              <div><h2>Recent Exchanges</h2><p>Latest claim, purchase, and swap requests.</p></div>
              <a class="admin-text-link" href="#requests">Show all <span aria-hidden="true">›</span></a>
            </div>
            <?php if (empty($recentExchanges)): ?>
              <p class="admin-empty-note">No exchange requests have been made yet.</p>
            <?php else: ?>
              <div class="admin-activity-list">
                <?php foreach ($recentExchanges as $recentExchange): ?>
                  <?php
                    $exchangeStatus = $recentExchange['status'] ?? 'pending';
                    $exchangeCreatedAt = strtotime((string)($recentExchange['created_at'] ?? ''));
                    $exchangeTimeLabel = $exchangeCreatedAt !== false ? date('M j, g:i A', $exchangeCreatedAt) : 'Date not recorded';
                    $exchangeItemId = (string)($recentExchange['item_id'] ?? '');
                  ?>
                  <article class="admin-activity-row admin-exchange-row">
                    <span class="admin-exchange-icon" aria-hidden="true">⇄</span>
                    <div class="admin-row-person">
                      <strong><?= e($recentExchange['item_title'] ?? 'Campus resource') ?></strong>
                      <small><?= e($recentExchange['requester_name'] ?? $recentExchange['requester_email'] ?? 'Community member') ?></small>
                    </div>
                    <span class="admin-status-pill status-<?= e($exchangeStatus) ?>"><?= e(ucfirst($exchangeStatus)) ?></span>
                    <time class="admin-row-time"><?= e($exchangeTimeLabel) ?></time>
                    <a class="admin-open-exchange" href="<?= BASE_URL ?>/listing.php?id=<?= urlencode($exchangeItemId) ?>" aria-label="Open exchange for <?= e($recentExchange['item_title'] ?? 'campus resource') ?>">›</a>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        </div>

        <aside class="admin-quick-action">
          <span class="admin-quick-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/></svg>
          </span>
          <p class="admin-quick-eyebrow">ADMIN ACTION</p>
          <h2>Pending Approvals!</h2>
          <p>You have <?= $pendingUsers ?> new student account<?= $pendingUsers === 1 ? '' : 's' ?> waiting for verification.</p>
          <a href="#users" class="admin-review-button">Review now <span aria-hidden="true">→</span></a>
        </aside>
      </div>

      <section class="panel admin-panel admin-report-outcomes" id="report-outcomes">
        <div class="section-head">
          <h2>Exchange outcomes</h2>
          <p class="muted">Snapshot of listing statuses, request outcomes, and account approvals.</p>
        </div>
        <div class="feature-grid">
          <div class="feature-card"><h3>Listings by status</h3><p>Active: <?= $activeCount ?> · Reserved: <?= $reservedCount ?> · Claimed/Sold/Completed: <?= $completedCount ?> · Hidden: <?= $hiddenCount ?></p></div>
          <div class="feature-card"><h3>Request outcomes</h3><p>Pending: <?= (int)$requestStatusCounts['pending'] ?> · Accepted: <?= (int)$requestStatusCounts['accepted'] ?> · Completed: <?= (int)$requestStatusCounts['completed'] ?> · Declined: <?= (int)$requestStatusCounts['declined'] ?> · Cancelled: <?= (int)$requestStatusCounts['cancelled'] ?></p></div>
          <div class="feature-card"><h3>User accounts</h3><p>Active: <?= $activeUsers ?> · Pending approval: <?= $pendingUsers ?> · Inactive: <?= $inactiveUsers ?></p></div>
        </div>
      </section>

    <?php if ($editItem): ?>
      <div class="panel admin-panel" id="edit-listing">
        <div class="section-head">
          <h2>Edit listing</h2>
          <p class="muted">Update listing details, status, or image.</p>
        </div>
        <form method="post" class="form admin-edit-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="update_item">
          <input type="hidden" name="id" value="<?= e((string)($editItem['id'] ?? '')) ?>">
          <label>Title
            <input type="text" name="title" value="<?= e($editItem['title'] ?? '') ?>" required>
          </label>
          <label>Type
            <select name="type" required>
              <?php foreach (['Free','Donate','Reuse','Swap','Sell'] as $t): ?>
                <option <?= (($editItem['type'] ?? '') === $t) ? 'selected' : '' ?>><?= $t ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Price (₱)
            <input type="text" name="price" value="<?= e($editItem['price'] ?? '') ?>" placeholder="For Sell listings">
            <span class="muted small">Used when type is Sell. Leave blank for other types.</span>
          </label>
          <label>Category
            <input type="text" name="category" value="<?= e($editItem['category'] ?? '') ?>" required>
          </label>
          <label>Condition
            <input type="text" name="condition" value="<?= e($editItem['condition'] ?? 'Good condition') ?>" required>
          </label>
          <label>Image URL
            <input type="url" name="image" value="<?= e($editItem['image'] ?? '') ?>" required>
          </label>
          <label>Status
            <select name="status">
              <option value="active" <?= (($editItem['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
              <option value="hidden" <?= (($editItem['status'] ?? 'active') === 'hidden') ? 'selected' : '' ?>>Hidden</option>
            </select>
          </label>
          <div class="hero-actions">
            <button type="submit" class="btn btn-primary">Save changes</button>
            <a href="<?= BASE_URL ?>/admin.php#listings" class="btn btn-ghost">Cancel</a>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <div class="panel admin-panel" id="listings">
      <div class="section-head">
        <h2>Listings</h2>
        <p class="muted">Search, filter, edit, hide/unhide, or remove listings.</p>
      </div>

      <form method="get" class="toolbar admin-toolbar">
        <label class="toolbar-field toolbar-search">
          <span class="toolbar-label">Search</span>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Title, category, condition, or owner">
        </label>
        <label class="toolbar-field">
          <span class="toolbar-label">Type</span>
          <select name="type">
            <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All types</option>
            <?php foreach (['free','donate','reuse','swap','sell'] as $t): ?>
              <option value="<?= $t ?>" <?= $filterType === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="toolbar-field">
          <span class="toolbar-label">Status</span>
          <select name="status">
            <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All statuses</option>
            <?php foreach (['active','hidden','reserved','claimed','sold','completed'] as $st): ?>
              <option value="<?= $st ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="btn btn-primary btn-small">Apply</button>
        <a href="<?= BASE_URL ?>/admin.php" class="btn btn-ghost btn-small">Reset</a>
      </form>

      <?php if (empty($filteredItems)): ?>
        <div class="empty">
          <p><strong>No listings match your filters.</strong></p>
          <p class="muted">Try adjusting the search or filter options.</p>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Title</th>
                <th>Type</th>
                <th>Price</th>
                <th>Category</th>
                <th>Condition</th>
                <th>Owner</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($filteredItems as $item): ?>
                <?php $status = $item['status'] ?? 'active'; $price = trim((string)($item['price'] ?? '')); ?>
                <tr>
                  <td><strong><?= e($item['title'] ?? '') ?></strong></td>
                  <td><span class="tag tag-<?= strtolower(e($item['type'] ?? '')) ?>"><?= e($item['type'] ?? '') ?></span></td>
                  <td><?= (($item['type'] ?? '') === 'Sell' && $price !== '') ? '₱' . e($price) : '—' ?></td>
                  <td><?= e($item['category'] ?? '') ?></td>
                  <td><?= e($item['condition'] ?? '') ?></td>
                  <td><?= e($item['owner'] ?? '—') ?></td>
                  <td><span class="status-badge status-<?= e($status) ?>"><?= e(ucfirst($status)) ?></span></td>
                  <td>
                    <div class="actions-cell">
                      <a class="btn btn-ghost btn-small" href="<?= BASE_URL ?>/admin.php?edit=<?= urlencode((string)($item['id'] ?? '')) ?>#edit-listing">Edit</a>
                      <form method="post" class="inline-form">
          <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle_item_status">
                        <input type="hidden" name="id" value="<?= e((string)($item['id'] ?? '')) ?>">
                        <button type="submit" class="btn btn-ghost btn-small"><?= $status === 'active' ? 'Hide' : 'Unhide' ?></button>
                      </form>
                      <form method="post" class="inline-form" onsubmit="return confirm('Delete this listing permanently?');">
          <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_item">
                        <input type="hidden" name="id" value="<?= e((string)($item['id'] ?? '')) ?>">
                        <button type="submit" class="btn btn-danger btn-small">Delete</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel admin-panel" id="users">
      <div class="section-head">
        <h2>Users</h2>
        <p class="muted">Review registrations, approve pending accounts, and manage roles or access. You cannot change your own account here.</p>
      </div>

      <?php if (empty($filteredUsers)): ?>
        <div class="empty"><p><strong><?= empty($users) ? 'No users found.' : 'No users match your search.' ?></strong></p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="admin-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>ID Number</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($filteredUsers as $user): ?>
                <?php $uEmail = $user['email'] ?? ''; $isSelf = strtolower($uEmail) === strtolower(currentUser()['email'] ?? ''); $uStatus = $user['status'] ?? 'active'; $uRole = $user['role'] ?? 'user'; ?>
                <tr>
                  <td>
                    <div class="user-cell">
                      <?php $uAvatar = profileImageUrl($user['profile_image'] ?? ''); ?>
                      <?php if ($uAvatar !== ''): ?>
                        <img class="avatar-sm" src="<?= e($uAvatar) ?>" alt="" referrerpolicy="no-referrer">
                      <?php endif; ?>
                      <span><?= e($user['name'] ?? '') ?></span>
                    </div>
                  </td>
                  <td><?= e($user['id_number'] ?? '—') ?></td>
                  <td><?= e($uEmail) ?></td>
                  <td><span class="role-badge role-<?= e($uRole === 'admin' ? 'admin' : 'user') ?>"><?= e($uRole) ?></span></td>
                  <td><span class="status-badge status-<?= e($uStatus) ?>"><?= e(ucfirst($uStatus)) ?></span></td>
                  <td>
                    <div class="actions-cell">
                      <?php if ($isSelf): ?>
                        <span class="muted small">Current account</span>
                      <?php else: ?>
                        <?php if ($uStatus === 'pending'): ?>
                          <form method="post" class="inline-form">
          <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_user_status">
                            <input type="hidden" name="email" value="<?= e($uEmail) ?>">
                            <input type="hidden" name="status" value="active">
                            <button type="submit" class="btn btn-primary btn-small">Approve</button>
                          </form>
                          <form method="post" class="inline-form">
          <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_user_status">
                            <input type="hidden" name="email" value="<?= e($uEmail) ?>">
                            <input type="hidden" name="status" value="inactive">
                            <button type="submit" class="btn btn-danger btn-small">Reject</button>
                          </form>
                        <?php elseif ($uStatus === 'active'): ?>
                          <form method="post" class="inline-form">
          <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_user_status">
                            <input type="hidden" name="email" value="<?= e($uEmail) ?>">
                            <input type="hidden" name="status" value="inactive">
                            <button type="submit" class="btn btn-ghost btn-small">Deactivate</button>
                          </form>
                        <?php else: ?>
                          <form method="post" class="inline-form">
          <?= csrf_field() ?>
                            <input type="hidden" name="action" value="set_user_status">
                            <input type="hidden" name="email" value="<?= e($uEmail) ?>">
                            <input type="hidden" name="status" value="active">
                            <button type="submit" class="btn btn-ghost btn-small">Activate</button>
                          </form>
                        <?php endif; ?>
                        <form method="post" class="inline-form">
          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="toggle_user_role">
                          <input type="hidden" name="email" value="<?= e($uEmail) ?>">
                          <button type="submit" class="btn btn-ghost btn-small"><?= $uRole === 'admin' ? 'Make user' : 'Make admin' ?></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel admin-panel" id="requests">
      <div class="section-head">
        <h2>Requests overview</h2>
        <p class="muted">Recent claim, buy, or swap requests across listings. Open a listing to review the conversation and status.</p>
      </div>
      <?php $recentRequests = array_slice(array_reverse($requests), 0, 20); ?>
      <?php if (empty($recentRequests)): ?>
        <div class="empty"><p><strong>No requests yet.</strong></p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="admin-table admin-table-compact">
            <thead>
              <tr><th>Item</th><th>Requester</th><th>Owner</th><th>Status</th><th>Created</th><th>Action</th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentRequests as $r): ?>
                <tr>
                  <td><?= e($r['item_title'] ?? 'Listing') ?></td>
                  <td><?= e($r['requester_name'] ?? $r['requester_email'] ?? '') ?></td>
                  <td><?= e($r['owner_email'] ?? '') ?></td>
                  <td><span class="status-badge status-<?= e($r['status'] ?? 'pending') ?>"><?= e(ucfirst($r['status'] ?? 'pending')) ?></span></td>
                  <td><?= e($r['created_at'] ?? '') ?></td>
                  <td><a class="btn btn-ghost btn-small" href="<?= BASE_URL ?>/listing.php?id=<?= urlencode((string)($r['item_id'] ?? '')) ?>">Open</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel admin-panel" id="activity">
      <div class="section-head">
        <h2>Recent activity</h2>
        <p class="muted">Latest administrative and user actions recorded by the system.</p>
      </div>
      <?php if (empty($logs)): ?>
        <div class="empty"><p><strong>No activity recorded yet.</strong></p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="admin-table admin-table-compact">
            <thead>
              <tr>
                <th>Time</th>
                <th>Actor</th>
                <th>Action</th>
                <th>Target</th>
                <th>Details</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($logs as $log): ?>
                <tr>
                  <td><?= e($log['time'] ?? '') ?></td>
                  <td><?= e($log['actor'] ?? '') ?></td>
                  <td><?= e($log['action'] ?? '') ?></td>
                  <td><?= e($log['target'] ?? '') ?></td>
                  <td><?= e($log['details'] ?? '') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
