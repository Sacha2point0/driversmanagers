<?php
$items = [
    'admin/dashboard'    => ['/admin', 'Tableau de bord'],
    'admin/participants' => ['/admin/participants', 'Participants'],
    'admin/equipes'      => ['/admin/equipes', 'Équipes'],
    'admin/voiture'      => ['/admin/voiture', 'En voiture !'],
    'admin/code'         => ['/admin/code', 'Examen du code'],
    'admin/manuel'       => ['/admin/manuel', 'Manuel'],
    'admin/cas'          => ['/admin/cas', 'Conduite (IA)'],
    'admin/portrait'     => ['/admin/portrait', 'Portrait'],
    'admin/donnees'      =>['/admin/donnees', 'Données'],
];
?>
<nav class="admin-nav">
  <?php foreach ($items as $key => [$href, $label]): ?>
    <a href="<?= url($href) ?>" class="<?= ($nav ?? '') === $key ? 'active' : '' ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
  <a href="<?= url('/pleniere') ?>" target="_blank">Écran plénière ↗</a>
</nav>
