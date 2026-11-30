<?php /** @var array $teams @var int $profils @var int $refresh */
$half = (int) ceil(count($teams) / 2);
?>
<div class="pl-wrap">
  <div class="pl-head">
    <img src="<?= asset('img/cachet.svg') ?>" alt="">
    <div><span class="kicker">Le permis de manager</span><h1>Classement des équipes</h1></div>
    <div class="counter"><b id="enc"><?= (int) $profils ?></b>profils de drivers renseignés</div>
  </div>
  <div class="board" id="board">
    <?php // Remplissage en colonnes : 1 à N/2 à gauche, la suite à droite
    for ($i = 0; $i < $half; $i++):
        foreach ([$i, $i + $half] as $k):
            if (isset($teams[$k])): ?>
      <div class="row podium-<?= $k + 1 ?>"><span class="rk"><?= $k + 1 ?></span><span><?= e($teams[$k]['name']) ?></span><span class="pts"><?= (int) $teams[$k]['total'] ?></span></div>
            <?php else: ?>
      <div></div>
            <?php endif;
        endforeach;
    endfor; ?>
  </div>
</div>
<script>
(function () {
  var api = <?= json_encode(url('/api/pleniere')) ?>, every = <?= (int) $refresh ?> * 1000;
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
  function show(d) {
    document.getElementById('enc').textContent = d.profils;
    var half = Math.ceil(d.teams.length / 2), rows = [];
    for (var i = 0; i < half; i++) {
      [i, i + half].forEach(function (k) {
        var t = d.teams[k];
        rows.push(t ? '<div class="row podium-' + (k + 1) + '"><span class="rk">' + (k + 1) + '</span><span>' + esc(t.name) + '</span><span class="pts">' + t.total + '</span></div>' : '<div></div>');
      });
    }
    document.getElementById('board').innerHTML = rows.join('');
  }
  // XMLHttpRequest plutôt que fetch : fonctionne aussi sur les navigateurs anciens.
  // En cas d'échec, le dernier classement affiché reste à l'écran.
  function load() {
    var x = new XMLHttpRequest();
    x.open('GET', api + (api.indexOf('?') < 0 ? '?' : '&') + 't=' + Date.now());
    x.onload = function () { if (x.status === 200) { try { show(JSON.parse(x.responseText)); } catch (e) {} } };
    x.send();
  }
  setInterval(load, every);
})();
</script>
