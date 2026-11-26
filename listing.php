<?php
require_once __DIR__ . '/config.php';

$data = loadData();
$id = (string)($_GET['id'] ?? '');
$item = null;
$itemIndex = null;
foreach ($data['items'] ?? [] as $idx => $candidate) {
    if ((string)($candidate['id'] ?? '') === $id) {
        $item = $candidate;
        $itemIndex = $idx;
        break;
    }
}

$current = currentUser();
$currentEmail = strtolower($current['email'] ?? '');
$isOwner = $item && isLoggedIn() && (($item['owner'] ?? '') === ($current['email'] ?? ''));
$canViewHidden = $isOwner || isAdmin();
if (!$item || (($item['status'] ?? 'active') !== 'active' && !$canViewHidden)) {
    http_response_code(404);
    $pageTitle = 'Listing not available';
    include __DIR__ . '/header.php';
    ?>
    <section class="section">
      <div class="container narrow">
        <div class="empty">
          <p><strong>Listing not available.</strong></p>
          <p class="muted">This listing may have been removed, hidden, or the link may be incorrect.</p>
          <p style="margin-top:1rem;"><a href="<?= BASE_URL ?>/browse.php" class="btn btn-primary">Back to Browse</a></p>
        </div>
      </div>
    </section>
    <?php include __DIR__ . '/footer.php'; exit; ?>
<?php }

function requestActionLabel($type) {
    if ($type === 'Sell') return 'Request to buy';
    if ($type === 'Free' || $type === 'Donate') return 'Claim this item';
    if ($type === 'Swap') return 'Propose a swap';
    return 'Request this item';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isLoggedIn()) redirect('/signin.php?error=Please+sign+in');
    verify_csrf();
    $data = loadData(); // reload freshest
    $item = null;
    foreach ($data['items'] ?? [] as $candidate) {
        if ((string)($candidate['id'] ?? '') === $id) { $item = $candidate; break; }
    }
    if (!$item) redirect('/browse.php');

    $action = $_POST['action'] ?? '';
    $me = currentUser();
    $meEmail = strtolower($me['email'] ?? '');
    $meName = $me['name'] ?? ($me['email'] ?? 'User');
    $ownerEmail = strtolower($item['owner'] ?? '');
    $itemType = $item['type'] ?? '';
    $itemTitle = $item['title'] ?? 'Listing';

    if ($action === 'create_request') {
        if ($meEmail === $ownerEmail) redirect('/listing.php?id=' . urlencode($id) . '&error=You+cannot+request+your+own+listing');
        if (($item['status'] ?? 'active') !== 'active') redirect('/listing.php?id=' . urlencode($id) . '&error=This+listing+is+not+available');
        $body = cleanText($_POST['message'] ?? '', 1000);
        if ($body === '') redirect('/listing.php?id=' . urlencode($id) . '&error=Please+enter+a+message');
        foreach ($data['requests'] ?? [] as $r) {
            if ((string)($r['item_id'] ?? '') === $id && strtolower($r['requester_email'] ?? '') === $meEmail && !in_array($r['status'] ?? 'pending', ['declined','cancelled'], true)) {
                redirect('/listing.php?id=' . urlencode($id) . '&error=You+already+have+an+active+request+for+this+item');
            }
        }
        $reqId = time() . '-' . bin2hex(random_bytes(3));
        $data['requests'][] = [
            'id' => $reqId,
            'item_id' => (string)($item['id'] ?? $id),
            'item_title' => $itemTitle,
            'item_type' => $itemType,
            'owner_email' => $item['owner'] ?? '',
            'requester_email' => $me['email'] ?? '',
            'requester_name' => $meName,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'messages' => [[
                'sender_email' => $me['email'] ?? '',
                'sender_name' => $meName,
                'body' => $body,
                'created_at' => date('Y-m-d H:i:s'),
            ]],
        ];
        saveData($data);
        logActivity('request_created', 'New request for listing: ' . $itemTitle, (string)($item['id'] ?? $id));
        $actionWord = 'requested';
        if ($itemType === 'Sell') $actionWord = 'requested to buy';
        elseif ($itemType === 'Swap') $actionWord = 'proposed a swap for';
        elseif ($itemType === 'Free' || $itemType === 'Donate') $actionWord = 'wants to claim';
        addNotification($item['owner'] ?? '', $meName . ' ' . $actionWord . ' your item: "' . $itemTitle . '".', '/listing.php?id=' . urlencode($id), 'request_created');
        redirect('/listing.php?id=' . urlencode($id) . '&msg=Request+sent');
    }

    if ($action === 'send_message') {
        $requestId = (string)($_POST['request_id'] ?? '');
        $body = cleanText($_POST['message'] ?? '', 1000);
        if ($body === '') redirect('/listing.php?id=' . urlencode($id) . '&error=Message+cannot+be+empty');
        $found = false;
        foreach ($data['requests'] as &$r) {
            if ((string)($r['id'] ?? '') !== $requestId) continue;
            $isReqOwner = strtolower($r['owner_email'] ?? '') === $meEmail;
            $isRequester = strtolower($r['requester_email'] ?? '') === $meEmail;
            if (!$isReqOwner && !$isRequester && !isAdmin()) break;
            if (!isset($r['messages']) || !is_array($r['messages'])) $r['messages'] = [];
            $r['messages'][] = [
                'sender_email' => $me['email'] ?? '',
                'sender_name' => $meName,
                'body' => $body,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            $found = true;
            $recipientEmail = $isReqOwner ? ($r['requester_email'] ?? '') : ($r['owner_email'] ?? '');
            saveData($data);
            logActivity('request_message', 'Message sent for listing: ' . ($r['item_title'] ?? $itemTitle), $requestId);
            addNotification($recipientEmail, $meName . ' sent you a message about "' . ($r['item_title'] ?? $itemTitle) . '".', '/listing.php?id=' . urlencode($id), 'request_message');
            break;
        }
        unset($r);
        if ($found) redirect('/listing.php?id=' . urlencode($id) . '&msg=Message+sent');
        redirect('/listing.php?id=' . urlencode($id) . '&error=Unable+to+send+message');
    }

    if ($action === 'update_status') {
        $requestId = (string)($_POST['request_id'] ?? '');
        $newStatus = (string)($_POST['status'] ?? '');
        $found = false;
        foreach ($data['requests'] as $i => &$r) {
            if ((string)($r['id'] ?? '') !== $requestId) continue;
            $isReqOwner = strtolower($r['owner_email'] ?? '') === $meEmail;
            $isRequester = strtolower($r['requester_email'] ?? '') === $meEmail;
            $allowed = false;
            if ($isReqOwner && in_array($newStatus, ['accepted','declined','completed'], true)) $allowed = true;
            if ($isRequester && $newStatus === 'cancelled') $allowed = true;
            if (isAdmin() && in_array($newStatus, ['accepted','declined','completed','cancelled'], true)) $allowed = true;
            if (!$allowed) break;
            $r['status'] = $newStatus;
            $found = true;
            $recipientEmail = $isReqOwner ? ($r['requester_email'] ?? '') : ($r['owner_email'] ?? '');

            // Item/request side effects
            $itemIdx = null;
            foreach (($data['items'] ?? []) as $ii => $it) { if ((string)($it['id'] ?? '') === (string)($r['item_id'] ?? $id)) { $itemIdx = $ii; break; } }
            if ($newStatus === 'accepted') {
                if ($itemIdx !== null) $data['items'][$itemIdx]['status'] = 'reserved';
                foreach ($data['requests'] as &$other) {
                    if ((string)($other['id'] ?? '') === $requestId) continue;
                    if ((string)($other['item_id'] ?? '') === (string)($r['item_id'] ?? $id) && ($other['status'] ?? 'pending') === 'pending') {
                        $other['status'] = 'declined';
                        addNotification($other['requester_email'] ?? '', 'Another request was accepted for "' . ($r['item_title'] ?? $itemTitle) . '". Your request was closed.', '/listing.php?id=' . urlencode((string)($r['item_id'] ?? $id)), 'request_auto_declined');
                    }
                }
                unset($other);
            }
            if ($newStatus === 'completed' && $itemIdx !== null) {
                $itType = $data['items'][$itemIdx]['type'] ?? ($r['item_type'] ?? '');
                $data['items'][$itemIdx]['status'] = ($itType === 'Sell') ? 'sold' : 'claimed';
            }

            saveData($data);
            logActivity('request_status_changed', 'Request status set to ' . $newStatus . ' for listing: ' . ($r['item_title'] ?? $itemTitle), $requestId);
            addNotification($recipientEmail, 'Request for "' . ($r['item_title'] ?? $itemTitle) . '" was updated to ' . $newStatus . '.', '/listing.php?id=' . urlencode((string)($r['item_id'] ?? $id)), 'request_status');
            break;
        }
        unset($r);
        if ($found) redirect('/listing.php?id=' . urlencode($id) . '&msg=Status+updated');
        redirect('/listing.php?id=' . urlencode($id) . '&error=Unable+to+update+status');
    }

    redirect('/listing.php?id=' . urlencode($id));
}

$data = loadData();
$item = null;
foreach ($data['items'] ?? [] as $candidate) {
    if ((string)($candidate['id'] ?? '') === $id) { $item = $candidate; break; }
}
$ownerEmailRaw = $item['owner'] ?? '';
$ownerName = '';
$ownerProfileImage = '';
foreach ($data['users'] ?? [] as $u) {
    if (strtolower($u['email'] ?? '') === strtolower($ownerEmailRaw)) { $ownerName = $u['name'] ?? ''; $ownerProfileImage = $u['profile_image'] ?? ''; break; }
}
$ownerCompleted = ($ownerEmailRaw !== '') ? completedExchangeCount($ownerEmailRaw, $data) : 0;
$status = $item['status'] ?? 'active';
$type = $item['type'] ?? '';
$price = trim((string)($item['price'] ?? ''));
$pageTitle = $item['title'] ?? 'Listing details';
$msg = $_GET['msg'] ?? null;
$error = $_GET['error'] ?? null;

$allItemRequests = array_values(array_filter($data['requests'] ?? [], function ($r) use ($id) {
    return (string)($r['item_id'] ?? '') === $id;
}));
$myRequest = null;
if (isLoggedIn() && !$isOwner) {
    foreach ($allItemRequests as $r) {
        if (strtolower($r['requester_email'] ?? '') === $currentEmail) { $myRequest = $r; }
    }
}

$actionLabel = requestActionLabel($type);
include __DIR__ . '/header.php';
?>

<section class="section">
  <div class="container">
    <p><a href="<?= BASE_URL ?>/browse.php" class="muted">&larr; Back to Browse</a></p>

    <?php if ($msg): ?><div class="alert alert-success" role="status"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

    <div class="listing-detail">
      <div class="listing-detail-media">
        <img src="<?= e(assetUrl($item['image'] ?? '')) ?>" alt="<?= e($item['title'] ?? 'Listing image') ?>" referrerpolicy="no-referrer">
      </div>
      <div class="listing-detail-body panel">
        <div class="card-meta">
          <span class="tag tag-<?= e(strtolower($type)) ?>"><?= e($type) ?></span>
          <span class="card-category"><?= e($item['category'] ?? '') ?></span>
        </div>
        <h1 class="page-title"><?= e($item['title'] ?? '') ?></h1>
        <?php if ($type === 'Sell' && $price !== ''): ?>
          <p class="price listing-detail-price">₱<?= e($price) ?></p>
        <?php endif; ?>
        <dl class="listing-detail-meta">
          <div><dt>Condition</dt><dd><?= e($item['condition'] ?? '—') ?></dd></div>
          <div><dt>Status</dt><dd><span class="status-badge status-<?= e($status) ?>"><?= e(ucfirst($status)) ?></span></dd></div>
          <?php if (!empty($item['created_at'])): ?>
            <div><dt>Posted</dt><dd><?= e($item['created_at']) ?></dd></div>
          <?php endif; ?>
          <?php if ($ownerName !== '' || $ownerEmailRaw !== ''): ?>
            <div><dt>Shared by</dt><dd>
              <span class="user-cell"><?php $oAvatar = assetUrl($ownerProfileImage); ?><?php if ($oAvatar !== ''): ?><img class="avatar-sm" src="<?= e($oAvatar) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?><span><?= e($ownerName !== '' ? $ownerName : $ownerEmailRaw) ?></span></span>
              <?php if ($ownerCompleted > 0): ?><span class="muted small"> · <?= (int)$ownerCompleted ?> completed exchange<?= $ownerCompleted === 1 ? '' : 's' ?></span><?php endif; ?>
            </dd></div>
          <?php endif; ?>
        </dl>
        <div class="hero-actions" style="margin-top:1.25rem;">
          <a href="<?= BASE_URL ?>/browse.php" class="btn btn-ghost">Back to listings</a>
          <?php if (isLoggedIn()): ?>
            <a href="<?= BASE_URL ?>/operations.php" class="btn btn-primary">Go to Operations</a>
          <?php else: ?>
            <a href="<?= BASE_URL ?>/signin.php" class="btn btn-primary">Sign in to request</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="panel request-panel">
      <h2>Claim &amp; communication</h2>
      <?php if (!isLoggedIn()): ?>
        <p class="muted">Sign in to <?= e(strtolower($actionLabel)) ?> and message the owner through the system.</p>
        <p style="margin-top:0.75rem;"><a href="<?= BASE_URL ?>/signin.php" class="btn btn-primary">Sign in</a> <a href="<?= BASE_URL ?>/signup.php" class="btn btn-ghost">Create account</a></p>

      <?php elseif ($isOwner): ?>
        <p class="muted">Review requests for this listing and communicate with interested students below.</p>
        <?php if (empty($allItemRequests)): ?>
          <div class="empty" style="margin-top:1rem;"><p><strong>No requests yet.</strong></p><p class="muted">When someone claims or requests this item, their message will appear here.</p></div>
        <?php else: ?>
          <div class="request-list">
            <?php foreach (array_reverse($allItemRequests) as $r): ?>
              <?php $rStatus = $r['status'] ?? 'pending'; $msgs = $r['messages'] ?? []; ?>
              <div class="request-card">
                <div class="request-head">
                  <div>
                    <strong><?= e($r['requester_name'] ?? $r['requester_email'] ?? 'Student') ?></strong>
                    <p class="muted small">Requested on <?= e($r['created_at'] ?? '') ?></p>
                  </div>
                  <span class="status-badge status-<?= e($rStatus) ?>"><?= e(ucfirst($rStatus)) ?></span>
                </div>
                <div class="thread">
                  <?php foreach ($msgs as $m): ?>
                    <?php $mineMsg = strtolower($m['sender_email'] ?? '') === $currentEmail; ?>
                    <div class="message <?= $mineMsg ? 'mine' : '' ?>">
                      <div class="message-meta"><strong><?= e($m['sender_name'] ?? 'User') ?></strong> · <?= e($m['created_at'] ?? '') ?></div>
                      <div><?= nl2br(e($m['body'] ?? '')) ?></div>
                    </div>
                  <?php endforeach; ?>
                </div>
                <form method="post" class="form" style="margin-top:0.5rem;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="send_message">
                  <input type="hidden" name="request_id" value="<?= e($r['id'] ?? '') ?>">
                  <label>Reply
                    <textarea name="message" rows="3" required placeholder="Write a message to coordinate pickup, payment, or swap details..."></textarea>
                  </label>
                  <button type="submit" class="btn btn-primary btn-small">Send message</button>
                </form>
                <div class="request-actions">
                  <?php if ($rStatus === 'pending'): ?>
                    <form method="post" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="request_id" value="<?= e($r['id'] ?? '') ?>"><input type="hidden" name="status" value="accepted"><button type="submit" class="btn btn-ghost btn-small">Accept</button></form>
                    <form method="post" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="request_id" value="<?= e($r['id'] ?? '') ?>"><input type="hidden" name="status" value="declined"><button type="submit" class="btn btn-danger btn-small">Decline</button></form>
                  <?php endif; ?>
                  <?php if (in_array($rStatus, ['pending','accepted'], true)): ?>
                    <form method="post" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="request_id" value="<?= e($r['id'] ?? '') ?>"><input type="hidden" name="status" value="completed"><button type="submit" class="btn btn-ghost btn-small">Mark completed</button></form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      <?php else: ?>
        <?php if ($myRequest): ?>
          <?php $rStatus = $myRequest['status'] ?? 'pending'; $msgs = $myRequest['messages'] ?? []; ?>
          <p class="muted">Your request status: <span class="status-badge status-<?= e($rStatus) ?>"><?= e(ucfirst($rStatus)) ?></span></p>
          <p class="muted small">Use the messages below to coordinate with <strong><?= e($ownerName ?: 'the owner') ?></strong>.</p>
          <div class="request-card" style="margin-top:1rem;">
            <div class="thread">
              <?php foreach ($msgs as $m): ?>
                <?php $mineMsg = strtolower($m['sender_email'] ?? '') === $currentEmail; ?>
                <div class="message <?= $mineMsg ? 'mine' : '' ?>">
                  <div class="message-meta"><strong><?= e($m['sender_name'] ?? 'User') ?></strong> · <?= e($m['created_at'] ?? '') ?></div>
                  <div><?= nl2br(e($m['body'] ?? '')) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
            <?php if (!in_array($rStatus, ['cancelled','declined','completed'], true)): ?>
              <form method="post" class="form" style="margin-top:0.5rem;">
                  <?= csrf_field() ?>
                <input type="hidden" name="action" value="send_message">
                <input type="hidden" name="request_id" value="<?= e($myRequest['id'] ?? '') ?>">
                <label>Send a message
                  <textarea name="message" rows="3" required placeholder="Reply to coordinate details..."></textarea>
                </label>
                <button type="submit" class="btn btn-primary btn-small">Send message</button>
              </form>
              <div class="request-actions">
                <form method="post" class="inline-form">
                  <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="request_id" value="<?= e($myRequest['id'] ?? '') ?>"><input type="hidden" name="status" value="cancelled"><button type="submit" class="btn btn-ghost btn-small">Cancel request</button></form>
              </div>
            <?php else: ?>
              <p class="muted small" style="margin-top:0.5rem;">This request is <?= e($rStatus) ?>. If you need to try again, contact the owner with a new request when available.</p>
            <?php endif; ?>
          </div>
        <?php elseif (($item['status'] ?? 'active') === 'active'): ?>
          <?php if (!empty($item['meetup_location'])): ?><p class="muted small">Suggested meetup: <strong><?= e($item['meetup_location']) ?></strong></p><?php endif; ?>
          <p class="muted">Send a request to <strong><?= e($ownerName ?: 'the owner') ?></strong> and use messages here to coordinate pickup, payment, or swap details.</p>
          <form method="post" class="form" style="margin-top:1rem;">
                  <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_request">
            <label>Message
              <textarea name="message" rows="4" required placeholder="Hi, I'm interested in this item. When and where on campus can we meet?"></textarea>
            </label>
            <button type="submit" class="btn btn-primary"><?= e($actionLabel) ?></button>
          </form>
        <?php else: ?>
          <p class="muted">This listing is not currently available (status: <?= e(ucfirst($item['status'] ?? 'unavailable')) ?>). You can browse other items or check back later.</p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>