<?php
include ROOT . '/views/admin/_nav.php';
$played = array_filter($rows, fn ($r) => (int) $r['essais'] > 0);
?>
<h1>En voiture !</h1>
<?php if (!$configured): ?>
  <div class="flash error"><?= fr('Le jeu n’est pas relié : renseignez jeu.url et jeu.secret dans config/config.php (et la même clé dans la variable PERMIS_SECRET du site Node).') ?></div>
<?php endif; ?>
<p><?= count($played) ?> équipe(s) ont terminé au moins un essai.</p>
<p class="small"><?= fr('Le jeu renvoie chaque essai terminé ; seul le meilleur est gardé, tant que la séquence est ouverte. Points : 1 par niveau franchi (niveau atteint − 1), ' . $max . ' au plus. Une correction de l’animateur remplace le calcul ; videz le champ pour revenir au calcul.') ?></p>

<div class="table-wrap">
<table class="data">
  <tr><th>Équipe</th><th>Meilleur score</th><th>Niveau atteint</th><th>Distance</th><th>Essais</th><th>Points</th><th>Correction</th></tr>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><strong><?= e($r['equipe']) ?></strong></td>
      <?php if ((int) $r['essais'] > 0): ?>
        <td><?= (int) $r['best_score'] ?></td>
        <td><?= (int) $r['best_level'] ?></td>
        <td class="small"><?= (int) $r['best_distance'] ?> m</td>
        <td><?= (int) $r['essais'] ?></td>
      <?php else: ?>
        <td colspan="4" class="small">Pas encore d’essai terminé</td>
      <?php endif; ?>
      <td><strong><?= (int) $r['points'] ?></strong> / <?= $max ?><?= $r['points_override'] !== null ? ' <span class="small">(animateur)</span>' : '' ?></td>
      <td>
        <form method="post" action="<?= url('/admin/voiture/' . (int) $r['id'] . '/note') ?>" style="display:flex;gap:6px;align-items:center">
          <?= csrf_field() ?>
          <input type="number" name="points" min="0" max="<?= $max ?>" value="<?= e((string) ($r['points_override'] ?? '')) ?>" placeholder="/ <?= $max ?>" style="width:80px;padding:6px">
          <button class="btn small secondary">OK</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
</table>
</div>
