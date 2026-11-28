<?php
use App\Services\Portrait;
use App\Services\Signs;
/** @var array $portrait */
$P = $portrait;
$formes = [
    'net'     => 'Un driver net',
    'combine' => 'Un driver principal et des seconds',
    'egalite' => 'Deux drivers à égalité',
    'charge'  => 'Plusieurs drivers très marqués',
    'faible'  => 'Aucun driver déterminant',
];
$taux = $P['participants'] ? round(100 * $P['repondants'] / $P['participants']) : 0;
include ROOT . '/views/admin/_nav.php';
?>
<div class="admin-toolbar no-print">
  <h1 class="mt0">Portrait de l’organisation</h1>
  <?php if ($P['suffisant']): ?>
    <span>
      <a class="btn secondary small" href="<?= url('/admin/projection/portrait') ?>" target="_blank">Projeter la route ↗</a>
      <button type="button" class="btn small" onclick="window.print()">Imprimer ou enregistrer en PDF</button>
    </span>
  <?php endif; ?>
</div>
<p class="small no-print">Synthèse anonyme destinée à la direction de Sogea-Satom : aucune donnée individuelle, aucun nom, aucune équipe. Elle n’est calculée qu’à partir de <?= Portrait::MIN_REPONDANTS ?> bilans remplis.</p>

<?php if (!$P['suffisant']): ?>
  <div class="card soft"><p class="mb0 mt0"><strong><?= (int) $P['repondants'] ?> bilan(s) rempli(s) sur <?= (int) $P['participants'] ?>.</strong> Le portrait s’affichera à partir de <?= Portrait::MIN_REPONDANTS ?> bilans, pour qu’aucun profil individuel ne puisse être deviné.</p></div>
  <?php return; ?>
<?php endif; ?>

<section class="portrait-couverture">
  <?php $portrait = $P; $anime = false; include ROOT . '/views/admin/_route.php'; ?>
</section>

<section class="portrait-page">
  <div class="kicker">Le permis de manager · Sogea-Satom</div>
  <h2 class="mt0">La carte des drivers</h2>
  <p class="small">Pour chaque driver, la part des managers selon l’intensité de leur score (sur 40). Les drivers sont classés du plus présent au moins présent.</p>
  <div class="carte-drivers">
    <?php foreach ($P['drivers'] as $d): ?>
      <div class="cd-col">
        <?= Signs::svg($d['code'], 56) ?>
        <div class="cd-nom"><?= e($drivers[$d['code']]['nom']) ?></div>
        <div class="cd-pct"><?= $d['present'] ?><small> %</small></div>
        <div class="cd-barre" aria-label="<?= $d['fort'] ?> % très marqué, <?= $d['marque'] ?> % marqué, <?= $d['faible'] ?> % peu déterminant">
          <?php foreach (['fort', 'marque', 'faible'] as $niv): ?>
            <div class="cd-seg <?= $niv ?>" style="flex: <?= max($d[$niv], 0.001) ?>"><?= $d[$niv] >= 7 ? $d[$niv] : '' ?></div>
          <?php endforeach; ?>
        </div>
        <div class="cd-moy small">Score moyen <?= number_format($d['moyenne'], 1, ',', ' ') ?></div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="cd-legende small">
    <span><i class="fort"></i>Très marqué (plus de 30)</span>
    <span><i class="marque"></i>Marqué (21 à 30)</span>
    <span><i class="faible"></i>Peu déterminant (20 ou moins)</span>
  </div>

  <div class="cols portrait-duo">
    <div>
      <h3>Les duos les plus fréquents</h3>
      <p class="small">Part des managers chez qui les deux drivers sont marqués.</p>
      <?php foreach ($P['duos'] as $duo): ?>
        <div class="pt-ligne">
          <span class="pt-signes"><?= Signs::svg($duo['drivers'][0], 26) ?><?= Signs::svg($duo['drivers'][1], 26) ?></span>
          <span class="pt-lib"><?= e($drivers[$duo['drivers'][0]]['nom'] . ' + ' . $drivers[$duo['drivers'][1]]['nom']) ?></span>
          <span class="pt-trk"><i style="width: <?= $duo['pct'] ?>%"></i></span>
          <b><?= $duo['pct'] ?> %</b>
        </div>
      <?php endforeach; ?>
      <?php if (!$P['duos']): ?><p class="small">Aucun duo : peu de managers ont deux drivers marqués.</p><?php endif; ?>
    </div>
    <div>
      <h3>La forme des profils</h3>
      <p class="small">Comment les drivers se combinent chez chaque manager.</p>
      <?php foreach ($formes as $k => $label): ?>
        <div class="pt-ligne sans-signe">
          <span class="pt-lib"><?= e($label) ?></span>
          <span class="pt-trk"><i style="width: <?= $P['formes'][$k] ?>%"></i></span>
          <b><?= $P['formes'][$k] ?> %</b>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="portrait-page">
  <h2 class="mt0">Les phrases qui leur ressemblent</h2>
  <p class="small">Parmi les <?= count(content('questionnaire')['questions']) ?> affirmations du bilan de conduite, celles où les managers se reconnaissent le plus et le moins (moyenne de 0 « ce n’est pas moi » à <?= (int) $P['echelle_max'] ?> « c’est tout à fait moi »).</p>
  <div class="cols">
    <?php foreach (['items_haut' => 'Ce qui leur ressemble le plus', 'items_bas' => 'Ce qui leur ressemble le moins'] as $k => $titre): ?>
      <div>
        <h3><?= e($titre) ?></h3>
        <?php foreach ($P[$k] as $q): ?>
          <div class="pt-phrase">
            <?= Signs::svg($q['driver'], 26) ?>
            <span>« <?= e($q['texte']) ?> »</span>
            <b><?= number_format($q['moyenne'], 1, ',', ' ') ?></b>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <?php $E = $P['epreuves']; if ($E['criteres'] || $E['reconnaissance']): ?>
    <h2>Ce que les managers savent déjà faire</h2>
    <div class="cols">
      <?php if ($E['criteres']): ?>
        <div>
          <h3>Face à une situation de management</h3>
          <p class="small">Épreuve de conduite : part des <?= (int) $E['reponses'] ?> réponses d’équipe qui remplissent chaque critère.</p>
          <?php foreach ($E['criteres'] as $c): ?>
            <div class="pt-ligne sans-signe">
              <span class="pt-lib"><?= e($c['label']) ?></span>
              <span class="pt-trk vert"><i style="width: <?= $c['pct'] ?>%"></i></span>
              <b><?= $c['pct'] ?> %</b>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($E['reconnaissance']): ?>
        <div>
          <h3>Reconnaître un driver chez les autres</h3>
          <p class="small">Part des bonnes réponses des équipes, à l’examen du code (cartes) et à l’épreuve de conduite (situations).</p>
          <table class="data pt-table">
            <tr><th>Driver</th><th>Code</th><th>Conduite</th></tr>
            <?php foreach ($E['reconnaissance'] as $code => $r): ?>
              <tr>
                <td><?= Signs::svg($code, 22) ?> <?= e($drivers[$code]['nom']) ?></td>
                <td><?= $r['code'] === null ? '–' : $r['code'] . ' %' ?></td>
                <td><?= $r['cas'] === null ? '–' : $r['cas'] . ' %' ?></td>
              </tr>
            <?php endforeach; ?>
          </table>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="pt-methode small">
    <strong>Comment lire ce portrait.</strong>
    <?= (int) $P['repondants'] ?> managers sur <?= (int) $P['participants'] ?> ont rempli le bilan de conduite (<?= $taux ?> %).
    Les résultats sont déclaratifs et anonymes : ils décrivent des tendances de l’organisation, pas des personnes.
    Un driver n’est ni une qualité ni un défaut : c’est une injonction intériorisée, utile à petite dose, coûteuse quand elle devient automatique.
  </div>
</section>
