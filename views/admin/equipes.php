<?php
use App\Models\Team;
include ROOT . '/views/admin/_nav.php';
$noTeam = $members[0] ?? [];
$label = fn ($t) => $t['nickname'] ? $t['nickname'] . ' (' . $t['name'] . ')' : $t['name'];
// Liste d'affectation : « sans équipe » puis toutes les équipes.
$select = function (array $p) use ($teams, $label) { ?>
  <form method="post" action="<?= url('/admin/participants/' . (int) $p['id'] . '/equipe') ?>" class="move-form">
    <?= csrf_field() ?>
    <select name="team_id" data-autosubmit aria-label="Équipe de <?= e($p['first_name'] . ' ' . $p['last_name']) ?>">
      <option value="0" <?= empty($p['team_id']) ? 'selected' : '' ?>>— Sans équipe —</option>
      <?php foreach ($teams as $t): ?>
        <option value="<?= (int) $t['id'] ?>" <?= (int) ($p['team_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($label($t)) ?></option>
      <?php endforeach; ?>
    </select>
    <noscript><button class="btn small secondary">Affecter</button></noscript>
  </form>
<?php };
$memberRows = function (array $list) use ($select) { ?>
  <div class="table-wrap">
  <table class="data">
    <tr><th>Membre</th><th>Email</th><th>Affecter à</th></tr>
    <?php foreach ($list as $p): ?>
      <tr>
        <td><strong><?= e($p['last_name']) ?></strong> <?= e($p['first_name']) ?></td>
        <td class="small"><?= e($p['email']) ?></td>
        <td><?php $select($p); ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  </div>
<?php };
?>
<h1>Équipes</h1>
<p><?= count($teams) ?> équipe(s) · <?= array_sum(array_map('count', $members)) - count($noTeam) ?> participant(s) affecté(s)<?= $noTeam ? ' · <a href="#sans-equipe"><strong>' . count($noTeam) . ' sans équipe</strong></a>' : '' ?></p>
<p class="small"><?= fr('Pour changer un participant d’équipe, choisissez sa nouvelle équipe dans la liste : c’est enregistré aussitôt. Ses points restent à l’équipe qui les a gagnés.') ?></p>

<div class="card soft">
  <h3 class="mt0">Créer une équipe</h3>
  <form method="post" action="<?= url('/admin/equipes/ajouter') ?>" class="team-name">
    <?= csrf_field() ?>
    <input type="text" name="name" maxlength="100" minlength="<?= Team::MIN ?>" required autocomplete="off" placeholder="Nom officiel, ex. Équipe 21">
    <button class="btn small">Créer</button>
  </form>
</div>

<?php if ($teams): ?>
  <p class="team-jump">
    <?php foreach ($teams as $t): ?>
      <a class="pill" href="#equipe-<?= (int) $t['id'] ?>"><?= e($label($t)) ?> · <?= count($members[(int) $t['id']] ?? []) ?></a>
    <?php endforeach; ?>
  </p>
<?php endif; ?>

<?php if ($noTeam): ?>
  <div class="card team-card sans-equipe" id="sans-equipe">
    <h2 class="mt0">Sans équipe <span class="pill corail"><?= count($noTeam) ?></span></h2>
    <p class="small mt0"><?= fr('Ces participants ne peuvent pas faire les épreuves d’équipe : affectez-les à une équipe.') ?></p>
    <?php $memberRows($noTeam); ?>
  </div>
<?php endif; ?>

<?php foreach ($teams as $t): $id = (int) $t['id']; $list = $members[$id] ?? []; ?>
  <div class="card team-card" id="equipe-<?= $id ?>">
    <div class="team-head">
      <h2 class="mt0"><?= e($t['nickname'] ?: $t['name']) ?><?php if ($t['nickname']): ?> <span class="small muted">(<?= e($t['name']) ?>)</span><?php endif; ?></h2>
      <span class="small"><?= count($list) ?> membre(s) · <?= (int) ($points[$id] ?? 0) ?> pts</span>
    </div>

    <?php if ($list): ?>
      <?php $memberRows($list); ?>
    <?php else: ?>
      <p class="small muted">Aucun membre pour l’instant.</p>
    <?php endif; ?>

    <details class="team-admin">
      <summary>Renommer ou supprimer l’équipe</summary>
      <form method="post" action="<?= url('/admin/equipes/' . $id . '/officiel') ?>" class="team-name">
        <?= csrf_field() ?>
        <label class="small" style="min-width:130px">Nom officiel</label>
        <input type="text" name="name" value="<?= e($t['name']) ?>" maxlength="100" minlength="<?= Team::MIN ?>" required autocomplete="off">
        <button class="btn small secondary">Enregistrer</button>
      </form>
      <form method="post" action="<?= url('/admin/equipes/' . $id . '/nom') ?>" class="team-name">
        <?= csrf_field() ?>
        <label class="small" style="min-width:130px">Nom choisi</label>
        <input type="text" name="nickname" value="<?= e($t['nickname'] ?? '') ?>" maxlength="<?= Team::MAX ?>" autocomplete="off" placeholder="Pas encore choisi">
        <button class="btn small secondary">Enregistrer</button>
      </form>
      <p class="small"><?= fr('Le nom choisi (par l’équipe dans son espace) s’affiche dans le classement et en plénière ; vide, c’est le nom officiel qui s’affiche.') ?></p>
      <?php
        $warn = 'Supprimer l’équipe « ' . ($t['nickname'] ?: $t['name']) . ' » ?';
        $warn .= count($list) ? ' Ses ' . count($list) . ' membre(s) deviendront « sans équipe » (leur bilan de conduite est conservé).' : '';
        $warn .= (int) $t['results'] ? ' Ses résultats aux épreuves (' . (int) $t['results'] . ' saisie(s), ' . (int) ($points[$id] ?? 0) . ' pts) seront effacés.' : '';
        $warn .= ' Cette action est irréversible.';
      ?>
      <form method="post" action="<?= url('/admin/equipes/' . $id . '/supprimer') ?>">
        <?= csrf_field() ?>
        <button class="btn small corail" data-confirm="<?= e($warn) ?>">Supprimer l’équipe</button>
      </form>
    </details>
  </div>
<?php endforeach; ?>
