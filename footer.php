</main>

<?php if (empty($adminDashboardLayout) && empty($registerPageLayout)): ?>
<footer class="site-footer">
  <div class="container footer-inner">
    <p><strong><?= SCHOOL_NAME ?></strong> · <?= SITE_NAME ?></p>
    <p class="muted small">Waste less. Share more. Prototype for campus resource exchange.</p>
  </div>
</footer>
<?php endif; ?>

<script src="<?= BASE_URL ?>/js/app.js"></script>
</body>
</html>
