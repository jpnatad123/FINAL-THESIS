<?php require_once __DIR__ . '/config.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? SITE_NAME) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/style.css">
</head>
<body<?= !empty($adminDashboardLayout) ? ' class="admin-dashboard-page"' : (!empty($registerPageLayout) ? ' class="register-auth-page"' : '') ?>>

<?php if (empty($adminDashboardLayout)): ?>
<header class="site-header">
  <div class="container header-inner">
    <a href="<?= BASE_URL ?>/index.php" class="brand">
      <span class="brand-mark"><img src="<?= BASE_URL ?>/logo.png" alt="St. Cecilia's College logo"></span>
      <span>
        <strong><?= SITE_NAME ?></strong>
        <small><?= SCHOOL_NAME ?></small>
      </span>
    </a>
    <nav class="nav">
      <a href="<?= BASE_URL ?>/browse.php">Browse</a>
      <?php if (isLoggedIn()): ?>
        <a href="<?= BASE_URL ?>/operations.php">Operations</a>
        <?php if (isAdmin()): ?>
          <a href="<?= BASE_URL ?>/admin.php">Admin</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/profile.php">Profile</a>
        <?php $unreadCount = unreadNotificationCount(currentUser()['email'] ?? ''); ?>
        <a href="<?= BASE_URL ?>/notifications.php" class="notif-link">Notifications<?php if ($unreadCount > 0): ?> <span class="notif-badge" aria-label="<?= $unreadCount ?> unread"><?= $unreadCount ?></span><?php endif; ?></a>
        <?php $navAvatar = profileImageUrl(currentUser()['profile_image'] ?? ''); ?>
        <?php if ($navAvatar !== ''): ?>
          <img class="nav-avatar" src="<?= e($navAvatar) ?>" alt="Profile picture" referrerpolicy="no-referrer">
        <?php endif; ?>
        <span class="nav-user">Hi, <?= e(currentUser()['name']) ?></span>
        <a href="<?= BASE_URL ?>/login.php?logout=1" class="btn btn-ghost">Sign out</a>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/signin.php">Sign in</a>
        <a href="<?= BASE_URL ?>/signup.php" class="btn btn-primary">Join</a>
      <?php endif; ?>
    </nav>
  </div>
</header>
<?php endif; ?>

<main>