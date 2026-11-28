<?php /** @var array $portrait */ ?>
<div class="pl-route">
  <?php if (!$portrait['suffisant']): ?>
    <p style="font-size:24px;text-align:center;padding-top:30vh">Pas encore assez de bilans remplis pour afficher la carte des drivers.</p>
  <?php else: $anime = true; include ROOT . '/views/admin/_route.php'; ?>
  <?php endif; ?>
</div>
