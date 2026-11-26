<?php
require_once __DIR__ . '/config.php';
$data = loadData();
$pageTitle = SITE_NAME . ' — Waste less. Share more.';
$totalKg = 3.8;
$itemCount = count($data['items']);
include __DIR__ . '/header.php';
?>

<section class="hero">
  <div class="container hero-grid">
    <div class="hero-copy">
      <span class="pill">A campus initiative for sharing more and wasting less</span>
      <h1>Good resources deserve another life.</h1>
      <p class="lead">Share, donate, reuse, or swap useful campus items with fellow students, faculty, and staff at St. Cecilia's.</p>
      <div class="tags">
        <span>Free</span><span>Donate</span><span>Reuse</span><span>Swap</span>
      </div>
      <div class="hero-actions">
        <a class="btn btn-primary" href="<?= BASE_URL ?>/browse.php">Browse resources</a>
        <?php if (isLoggedIn()): ?>
          <a class="btn btn-ghost" href="<?= BASE_URL ?>/operations.php">Share an item</a>
        <?php else: ?>
          <a class="btn btn-ghost" href="<?= BASE_URL ?>/signup.php">Create account</a>
        <?php endif; ?>
      </div>
    </div>

    <aside class="hero-panel">
      <h3>Made for everyday campus needs</h3>
      <ul class="hero-points">
        <li>
          <span class="point-icon">↺</span>
          <span><strong>Pass it on</strong> Give reviewers, supplies, and gear a second home instead of letting them go unused.</span>
        </li>
        <li>
          <span class="point-icon">◎</span>
          <span><strong>Meet on campus</strong> Keep exchanges simple and familiar within the school community.</span>
        </li>
        <li>
          <span class="point-icon">✦</span>
          <span><strong>Share with purpose</strong> List items as free, donation, reuse, or swap in just a few steps.</span>
        </li>
      </ul>
    </aside>
  </div>
</section>

<section class="section section-alt">
  <div class="container">
    <p class="eyebrow">How it works</p>
    <h2>Useful things belong in the hands of the next student.</h2>
    <p class="lead">Pass on reviewers, yellow pads, PE gear, umbrellas, and other everyday essentials so they can keep helping around campus.</p>
    <div class="feature-grid">
      <div class="feature-card">
        <h3>Discover</h3>
        <p>Browse available items shared by the community and find what you need close to home.</p>
      </div>
      <div class="feature-card">
        <h3>Connect</h3>
        <p>Coordinate simple meetups on campus to pick up, donate, reuse, or swap resources.</p>
      </div>
      <div class="feature-card">
        <h3>Contribute</h3>
        <p>List items you no longer use and make it easier for someone else to get started.</p>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <p class="eyebrow">Campus impact</p>
    <h2>Small shares add up.</h2>
    <div class="stat-grid">
      <div class="stat-card">
        <span class="stat-num"><?= $totalKg ?> kg</span>
        <p>Estimated materials recirculated through the exchange.</p>
      </div>
      <div class="stat-card">
        <span class="stat-num"><?= $itemCount ?></span>
        <p>Items currently listed and given another life.</p>
      </div>
      <div class="stat-card">
        <span class="stat-num">4 ways</span>
        <p>To share: offer items for free, donate, reuse, or swap.</p>
      </div>
    </div>
  </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
