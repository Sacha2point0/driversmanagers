<?php
/**
 * La route des drivers : un panneau par driver, d'autant plus proche et plus grand que le driver est présent.
 * @var array $portrait  résultat de Portrait::build()
 * @var array $drivers   content('drivers')
 * @var bool  $anime     les panneaux apparaissent un à un, du plus lointain au plus proche (projection)
 */
use App\Services\Signs;

// Emplacements, du plus proche (rang 0) au plus lointain (rang 4) : panneau, poteau, texte
$slots = [
    ['x' => 46,  'y' => 346, 's' => 128, 'pole' => [107, 470, 6, 96],  'tx' => 190, 'ty' => 508, 'anchor' => 'start',  'fs' => 40, 'ns' => 15, 'gap' => 22],
    ['x' => 520, 'y' => 312, 's' => 100, 'pole' => [567.5, 408, 5, 70], 'tx' => 570, 'ty' => 502, 'anchor' => 'middle', 'fs' => 32, 'ns' => 14, 'gap' => 19],
    ['x' => 163, 'y' => 268, 's' => 84,  'pole' => [203, 348, 4, 56],  'tx' => 152, 'ty' => 306, 'anchor' => 'end',    'fs' => 28, 'ns' => 13, 'gap' => 19],
    ['x' => 464, 'y' => 236, 's' => 62,  'pole' => [493.5, 296, 3, 42], 'tx' => 536, 'ty' => 262, 'anchor' => 'start',  'fs' => 23, 'ns' => 12, 'gap' => 17],
    ['x' => 255, 'y' => 210, 's' => 50,  'pole' => [278.5, 258, 3, 32], 'tx' => 244, 'ty' => 232, 'anchor' => 'end',    'fs' => 20, 'ns' => 12, 'gap' => 16],
];
$ordre = array_values($portrait['drivers']);
$anime = !empty($anime);
?>
<svg class="route<?= $anime ? ' anime' : '' ?>" viewBox="0 0 680 580" role="img" aria-labelledby="route-titre route-desc" xmlns="http://www.w3.org/2000/svg">
  <title id="route-titre">Notre conduite collective</title>
  <desc id="route-desc"><?= e(implode(', ', array_map(fn ($d) => $drivers[$d['code']]['nom'] . ' ' . $d['present'] . ' %', $ordre))) ?></desc>
  <defs><clipPath id="route-cadre"><rect width="680" height="580" rx="20"/></clipPath></defs>
  <g clip-path="url(#route-cadre)">
    <rect width="680" height="580" fill="#1226AA"/>
    <circle cx="470" cy="150" r="46" fill="#FF8672"/>
    <path d="M-20 180 C60 110 150 120 230 172 C290 130 360 128 420 170 C490 120 600 118 700 180 L700 200 L-20 200 Z" fill="#3BD4AE"/>
    <rect y="178" width="680" height="402" fill="#0D1C85"/>
    <path d="M366 178 L374 178 L590 580 L150 580 Z" fill="#2B40C6"/>
    <g fill="#fff">
      <path d="M369.2 250 L370.8 250 L371 262 L369 262 Z"/>
      <path d="M368.6 278 L371.4 278 L371.8 296 L368.2 296 Z"/>
      <path d="M368 316 L372 316 L372.6 342 L367.4 342 Z"/>
      <path d="M367 368 L373 368 L374 404 L366 404 Z"/>
      <path d="M365.5 436 L374.5 436 L376 486 L364 486 Z"/>
      <path d="M363.5 524 L376.5 524 L378 580 L362 580 Z"/>
    </g>
    <text x="32" y="50" font-weight="900" font-size="27" fill="#fff">Notre conduite collective</text>
    <text x="32" y="74" font-size="14" fill="#fff">Plus le panneau est proche, plus le driver est présent chez nos managers</text>
    <text x="32" y="94" font-size="12" fill="#fff" opacity=".75">Part des managers pour qui le driver est marqué ou très marqué · <?= (int) $portrait['repondants'] ?> répondants</text>

    <?php foreach (array_reverse($slots, true) as $rang => $s): $d = $ordre[$rang]; [$px, $py, $pw, $ph] = $s['pole']; ?>
      <g class="panneau" style="--ordre: <?= 4 - $rang ?>">
        <rect x="<?= $px ?>" y="<?= $py ?>" width="<?= $pw ?>" height="<?= $ph ?>" fill="#fff"/>
        <g transform="translate(<?= $s['x'] ?> <?= $s['y'] ?>)">
          <?php if ($d['code'] === 'sp'): // panneau bleu : liseré blanc pour qu'il se détache du fond ?>
            <rect x="<?= $s['s'] * .05 ?>" y="<?= $s['s'] * .05 ?>" width="<?= $s['s'] * .9 ?>" height="<?= $s['s'] * .9 ?>" rx="<?= $s['s'] * .16 ?>" fill="#fff"/>
          <?php endif; ?>
          <?= Signs::svg($d['code'], $s['s']) ?>
        </g>
        <text x="<?= $s['tx'] ?>" y="<?= $s['ty'] ?>" text-anchor="<?= $s['anchor'] ?>" font-weight="900" font-size="<?= $s['fs'] ?>" fill="#fff"><?= $d['present'] ?> %</text>
        <text x="<?= $s['tx'] ?>" y="<?= $s['ty'] + $s['gap'] ?>" text-anchor="<?= $s['anchor'] ?>" font-size="<?= $s['ns'] ?>" fill="#fff"><?= e($drivers[$d['code']]['nom']) ?></text>
      </g>
    <?php endforeach; ?>
  </g>
</svg>
