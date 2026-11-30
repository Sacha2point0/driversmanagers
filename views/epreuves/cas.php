<?php
/** @var array $c @var int $no @var array $limits @var ?array $submission @var array $attempts @var bool $closed @var int $maxEssais */
use App\Services\Signs;
$old = $_SESSION['cas_old'] ?? null;
$oldDriver = $_SESSION['cas_old_driver'] ?? null;
unset($_SESSION['cas_old'], $_SESSION['cas_old_driver']);
$drivers = content('drivers');
$maxR = (int) $limits['max_redaction'];
$bonus = (int) $limits['bonus_driver'];
$max = $maxR + $bonus;
$nb = count($limits['cas']);
$criteres = [
    'crit_accueil'    => 'Accueillir sa réaction',
    'crit_valorise'   => 'Valoriser son driver',
    'crit_permission' => 'Donner la permission',
    'crit_cadre'      => 'Proposer un cadre concret',
    'crit_piege'      => 'Éviter les pièges',
];
$last = $attempts ? $attempts[count($attempts) - 1] : null;
$lastFailed = $last && $last['ai_status'] === 'error';
$lastPending = $last && $last['ai_status'] === 'pending';
// Numéro du prochain essai : un essai non évalué (échec de l'IA) est remplacé, il ne compte pas.
$nextNo = $last ? ($lastFailed ? (int) $last['attempt_no'] : count($attempts) + 1) : 1;
$hasDone = (bool) array_filter($attempts, fn ($a) => $a['ai_status'] === 'done');
$canRetry = !$closed && !$lastPending && $nextNo <= $maxEssais;
$prefill = $old ?? ($last['answer'] ?? '');
$prefillDriver = $oldDriver ?? ($last['driver_guess'] ?? '');

/** Détail de la note d'un essai (ou de la réponse retenue) : note, critères, retour de l'examinateur. */
$noteCard = function (array $row, string $kicker, ?int $override = null) use ($maxR, $bonus, $max, $criteres): void {
    $redaction = $override ?? (int) $row['ai_score'];
    $ok = (bool) $row['driver_ok']; ?>
    <div class="card center">
      <span class="kicker"><?= e($kicker) ?></span>
      <p class="score-big"><?= $redaction + ($ok ? $bonus : 0) ?> <span style="font-size:22px">/ <?= $max ?></span></p>
      <p class="small mt0"><?= fr('Réponse : ' . $redaction . ' / ' . $maxR . ' · driver : ' . ($ok ? $bonus : 0) . ' / ' . $bonus) ?></p>
      <?php if ($override === null && $row['crit_accueil'] !== null): ?>
        <div class="criteres">
          <?php foreach ($criteres as $col => $label): $v = (int) $row[$col]; ?>
            <span class="<?= $v ? 'ok' : 'ko' ?>"><?= $v ? '✓' : '✗' ?> <?= e($label) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($row['feedback_ok']): ?>
      <div class="feu-vert"><h3>🟢 Ce qui fonctionne</h3><p class="mt0"><?= fr(e($row['feedback_ok'])) ?></p></div>
    <?php endif; ?>
    <?php if ($row['feedback_more']): ?>
      <div class="card soft"><h3>➜ Pour aller plus loin</h3><p class="mt0"><?= fr(e($row['feedback_more'])) ?></p></div>
    <?php endif;
};
?>
<span class="kicker">L’épreuve de conduite · Situation <?= (int) $no ?> sur <?= $nb ?></span>
<h1><?= e($c['titre']) ?></h1>

<?php if ($attempts): ?>
  <details class="card">
    <summary><strong>Relire la situation</strong></summary>
    <p><?= fr(e($c['contexte'])) ?></p>
    <?php foreach ($c['situation'] as $para): ?><p><?= fr(e($para)) ?></p><?php endforeach; ?>
    <p class="mb0"><strong><?= fr(e($c['mission'])) ?></strong></p>
  </details>

  <div class="essais">
    <?php foreach ($attempts as $a): $best = $submission && (int) $submission['best_attempt'] === (int) $a['attempt_no'] && $a['ai_status'] === 'done'; ?>
      <span class="essai <?= $best ? 'best' : '' ?>">
        Essai <?= (int) $a['attempt_no'] ?> ·
        <?php if ($a['ai_status'] === 'done'): ?><strong><?= (int) $a['total'] ?>/<?= $max ?></strong><?= $best ? ' ★ retenu' : '' ?>
        <?php elseif ($a['ai_status'] === 'pending'): ?>en lecture…
        <?php else: ?>non noté<?php endif; ?>
      </span>
    <?php endforeach; ?>
    <?php for ($i = count($attempts) + 1; $i <= $maxEssais && !$closed; $i++): ?>
      <span class="essai libre">Essai <?= $i ?> · disponible</span>
    <?php endfor; ?>
  </div>
<?php endif; ?>

<?php if ($closed): /* ---------- Situation terminée : note retenue et corrigé ---------- */ ?>
  <?php $ok = (bool) $submission['driver_ok']; $guess = $submission['driver_guess']; ?>
  <?php $noteCard($submission, 'Note retenue · essai ' . (int) $submission['best_attempt'], $submission['score_override'] !== null ? (int) $submission['score_override'] : null); ?>
  <div class="card">
    <span class="kicker">La réponse retenue</span>
    <p style="white-space:pre-line"><?= e($submission['answer']) ?></p>
  </div>
  <div class="carte-row corrige <?= $ok ? 'ok' : 'ko' ?>">
    <strong>Le driver en jeu</strong>
    <span class="pill <?= $ok ? 'vert' : 'corail' ?>"><?= $ok ? '✓ +' . $bonus . ' point bonus' : '✗ 0 point' ?></span>
    <div class="corrige-reponses" style="margin-top:8px">
      <span><?= Signs::svg($c['driver'], 26) ?> <strong><?= e($drivers[$c['driver']]['nom']) ?></strong></span>
      <?php if (!$ok && $guess): ?><span class="small">Votre équipe : <?= e($drivers[$guess]['nom'] ?? $guess) ?></span><?php endif; ?>
    </div>
  </div>
  <h2>Une réponse possible</h2>
  <div class="card">
    <p class="mt0" style="font-weight:700"><?= fr(e($c['reference'])) ?></p>
    <p class="small corrige-texte"><strong>À retenir :</strong> <?= fr(e($c['a_retenir'])) ?></p>
    <p class="small mb0"><?= fr('Ce n’est pas la seule bonne réponse : l’examinateur juge l’intention et l’effet du message, pas les mots exacts.') ?></p>
  </div>

<?php else: /* ---------- Situation en cours ---------- */ ?>
  <?php if (!$attempts): ?>
    <div class="card">
      <span class="kicker">Le contexte</span>
      <p><?= fr(e($c['contexte'])) ?></p>
      <span class="kicker">La situation</span>
      <?php foreach ($c['situation'] as $para): ?><p><?= fr(e($para)) ?></p><?php endforeach; ?>
    </div>
    <div class="card soft">
      <span class="kicker">Votre mission</span>
      <p class="mt0"><strong><?= fr(e($c['mission'])) ?></strong></p>
      <p class="small mt0"><?= fr('En 5 à 8 lignes, avec vos propres mots, comme si vous lui parliez. Vous avez ' . $maxEssais . ' essais : la meilleure note est retenue.') ?></p>
    </div>
  <?php endif; ?>

  <?php if ($lastPending): ?>
    <div class="flash info"><?= fr('L’examinateur lit votre essai ' . (int) $last['attempt_no'] . '. Rechargez la page dans quelques secondes.') ?></div>
  <?php elseif ($lastFailed): ?>
    <div class="flash info"><?= fr('L’examinateur n’a pas pu lire l’essai ' . (int) $last['attempt_no'] . '. Renvoyez-le ci-dessous : cet essai ne compte pas.') ?></div>
  <?php endif; ?>

  <?php if ($last && $last['ai_status'] === 'done'): $okLast = (bool) $last['driver_ok']; ?>
    <h2>Essai <?= (int) $last['attempt_no'] ?> : l’avis de l’examinateur</h2>
    <div class="card">
      <span class="kicker">Votre réponse</span>
      <p style="white-space:pre-line"><?= e($last['answer']) ?></p>
      <p class="small mb0">
        Driver choisi : <strong><?= e($drivers[$last['driver_guess']]['nom'] ?? '–') ?></strong>
        <span class="pill <?= $okLast ? 'vert' : 'corail' ?>"><?= $okLast ? '✓ c’est le bon' : '✗ ce n’est pas celui-là' ?></span>
      </p>
    </div>
    <?php $noteCard($last, 'Note de l’essai ' . (int) $last['attempt_no']); ?>
  <?php endif; ?>

  <?php if ($canRetry): ?>
    <?php if ($attempts && !$lastFailed): ?>
      <h2>Essai <?= $nextNo ?> sur <?= $maxEssais ?></h2>
      <p class="small mt0"><?= fr('Améliorez votre réponse à partir du retour de l’examinateur. Vous pouvez aussi changer de driver. Seule la meilleure note compte : vous ne perdez rien à réessayer.') ?></p>
    <?php endif; ?>
    <form method="post" action="<?= url('/cas/' . (int) $no) ?>" id="cas-form">
      <?= csrf_field() ?>
      <input type="hidden" name="essai" value="<?= $nextNo ?>">
      <div class="field">
        <label>Le driver en jeu <span class="small">(+<?= $bonus ?> point si c’est le bon)</span></label>
        <div class="zones zones-5">
          <?php foreach ($drivers as $code => $d): ?>
            <label>
              <input type="radio" name="driver" value="<?= e($code) ?>" <?= $prefillDriver === $code ? 'checked' : '' ?> required>
              <span><?= Signs::svg($code, 30) ?><?= e($d['nom']) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="field">
        <label for="answer">Ce que vous lui dites</label>
        <textarea id="answer" name="answer" required minlength="<?= (int) $limits['longueur_min'] ?>" maxlength="<?= (int) $limits['longueur_max'] ?>" style="min-height:200px"><?= e($prefill) ?></textarea>
        <p class="help"><span id="len">0</span> / <?= (int) $limits['longueur_max'] ?> caractères</p>
      </div>
      <button class="btn block" id="cas-btn" data-confirm="Envoyer l’essai <?= $nextNo ?> sur <?= $maxEssais ?> à l’examinateur pour toute l’équipe ?" data-busy="L’examinateur lit votre réponse…">Envoyer l’essai <?= $nextNo ?> sur <?= $maxEssais ?></button>
    </form>
    <script>
    (function () { var t = document.getElementById('answer'), l = document.getElementById('len');
      function u() { l.textContent = t.value.length; } t.addEventListener('input', u); u(); })();
    </script>
  <?php endif; ?>

  <?php if ($hasDone && !$lastPending): ?>
    <form method="post" action="<?= url('/cas/' . (int) $no . '/garder') ?>" class="center" style="margin-top:16px">
      <?= csrf_field() ?>
      <button class="btn secondary" data-confirm="Garder votre meilleure note (<?= (int) $submission['final_score'] ?>/<?= $max ?>) ? Vous verrez le corrigé et ne pourrez plus réessayer cette situation.">Garder ma meilleure note (<?= (int) $submission['final_score'] ?>/<?= $max ?>) et voir le corrigé</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
<p class="center"><a href="<?= url('/epreuve') ?>">← Retour à l’épreuve</a></p>
