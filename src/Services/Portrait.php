<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database as DB;

/**
 * Portrait de conduite de l'organisation : statistiques anonymes pour la direction du client.
 * Aucune donnée individuelle ne sort de ce service ; rien n'est calculé sous MIN_REPONDANTS.
 */
final class Portrait
{
    /** En dessous, une statistique d'ensemble pourrait laisser deviner des profils individuels. */
    public const MIN_REPONDANTS = 10;

    public const CRITERES = [
        'accueil'    => 'Accueil',
        'valorise'   => 'Valorisation',
        'permission' => 'Permission',
        'cadre'      => 'Cadre concret',
        'piege'      => 'Sans piège',
    ];

    public static function build(): array
    {
        $participants = (int) DB::value('SELECT COUNT(*) FROM participants');
        $rows = DB::all('SELECT answers, score_sp, score_fp, score_sf, score_fe, score_dt FROM questionnaire_results');
        $n = count($rows);
        $out = ['participants' => $participants, 'repondants' => $n, 'suffisant' => $n >= self::MIN_REPONDANTS];
        if (!$out['suffisant']) {
            return $out;
        }

        $seuil = (int) content('questionnaire')['lecture']['seuil'];
        $tresMarque = (int) content('questionnaire')['lecture']['tres_marque'];
        $levels = array_fill_keys(Questionnaire::DRIVERS, ['faible' => 0, 'marque' => 0, 'fort' => 0]);
        $sums = array_fill_keys(Questionnaire::DRIVERS, 0);
        $pairs = [];
        $formes = ['net' => 0, 'combine' => 0, 'egalite' => 0, 'charge' => 0, 'faible' => 0];
        $items = [];

        foreach ($rows as $r) {
            $scores = Questionnaire::scoresFromRow($r);
            foreach ($scores as $d => $v) {
                $levels[$d][Questionnaire::level($v)]++;
                $sums[$d] += $v;
            }
            // Duos : deux drivers marqués (au-dessus du seuil) chez la même personne
            $marques = array_keys(array_filter($scores, fn ($v) => $v > $seuil));
            for ($i = 0; $i < count($marques); $i++) {
                for ($j = $i + 1; $j < count($marques); $j++) {
                    $k = Questionnaire::pairKey($marques[$i], $marques[$j]);
                    $pairs[$k] = ($pairs[$k] ?? 0) + 1;
                }
            }
            // Forme du profil (mêmes catégories que le diagnostic individuel)
            $prof = Questionnaire::profile($scores);
            $forts = count(array_filter($scores, fn ($v) => $v > $tresMarque));
            $forme = $prof['faible'] ? 'faible' : ($forts >= 2 ? 'charge' : ($prof['egalite'] ? 'egalite' : ($prof['secondaires'] ? 'combine' : 'net')));
            $formes[$forme]++;
            foreach ((array) json_decode((string) $r['answers'], true) as $id => $v) {
                $items[$id][] = (int) $v;
            }
        }

        $drivers = [];
        foreach (Questionnaire::DRIVERS as $d) {
            $l = $levels[$d];
            $drivers[$d] = [
                'code'    => $d,
                'faible'  => self::pct($l['faible'], $n),
                'marque'  => self::pct($l['marque'], $n),
                'fort'    => self::pct($l['fort'], $n),
                'present' => self::pct($l['marque'] + $l['fort'], $n),
                'moyenne' => round($sums[$d] / $n, 1),
                'nb'      => $l['marque'] + $l['fort'],
            ];
        }
        // Du plus présent au moins présent (la moyenne départage)
        uasort($drivers, fn ($a, $b) => [$b['nb'], $b['moyenne']] <=> [$a['nb'], $a['moyenne']]);
        $out['drivers'] = $drivers;

        arsort($pairs);
        $out['duos'] = [];
        foreach (array_slice($pairs, 0, 3, true) as $k => $c) {
            $out['duos'][] = ['drivers' => explode('_', $k), 'pct' => self::pct($c, $n)];
        }
        $out['formes'] = array_map(fn ($c) => self::pct($c, $n), $formes);

        // Affirmations du questionnaire : moyenne de 0 à 4
        $questions = [];
        foreach (content('questionnaire')['questions'] as $q) {
            if (!empty($items[$q['id']])) {
                $questions[] = $q + ['moyenne' => array_sum($items[$q['id']]) / count($items[$q['id']])];
            }
        }
        usort($questions, fn ($a, $b) => $b['moyenne'] <=> $a['moyenne']);
        $out['items_haut'] = array_slice($questions, 0, 5);
        $out['items_bas'] = array_reverse(array_slice($questions, -5));
        $out['echelle_max'] = max(array_keys(content('questionnaire')['echelle']));

        $out['epreuves'] = self::epreuves();
        return $out;
    }

    /** Ce que les équipes savent déjà faire : critères de l'épreuve de conduite, reconnaissance des drivers. */
    private static function epreuves(): array
    {
        $crit = DB::one(
            'SELECT COUNT(*) AS n, AVG(crit_accueil) AS accueil, AVG(crit_valorise) AS valorise, AVG(crit_permission) AS permission,
                    AVG(crit_cadre) AS cadre, AVG(crit_piege) AS piege
             FROM case_submissions WHERE crit_accueil IS NOT NULL'
        );
        $criteres = [];
        if ((int) $crit['n'] > 0) {
            foreach (self::CRITERES as $k => $label) {
                $criteres[$k] = ['label' => $label, 'pct' => (int) round(100 * (float) $crit[$k])];
            }
            uasort($criteres, fn ($a, $b) => $b['pct'] <=> $a['pct']);
        }

        // Reconnaissance de chaque driver : cartes du code dont c'est la réponse principale, situations de conduite
        $reco = array_fill_keys(Questionnaire::DRIVERS, ['code_ok' => 0, 'code_n' => 0, 'cas_ok' => 0, 'cas_n' => 0]);
        $cartes = content('cartes')['cartes'];
        foreach (DB::all('SELECT placements FROM code_submissions') as $s) {
            foreach ((array) json_decode((string) $s['placements'], true) as $no => $zone) {
                $d = $cartes[$no]['accepte'][0] ?? null;
                if (isset($reco[$d])) {
                    $reco[$d]['code_n']++;
                    $reco[$d]['code_ok'] += in_array($zone, $cartes[$no]['accepte'], true) ? 1 : 0;
                }
            }
        }
        $cas = content('cas')['cas'];
        foreach (DB::all('SELECT case_no, driver_ok FROM case_submissions') as $s) {
            $d = $cas[(int) $s['case_no']]['driver'] ?? null;
            if (isset($reco[$d])) {
                $reco[$d]['cas_n']++;
                $reco[$d]['cas_ok'] += (int) $s['driver_ok'];
            }
        }
        $reconnaissance = [];
        foreach ($reco as $d => $r) {
            if ($r['code_n'] + $r['cas_n'] > 0) {
                $reconnaissance[$d] = [
                    'code' => $r['code_n'] ? self::pct($r['code_ok'], $r['code_n']) : null,
                    'cas'  => $r['cas_n'] ? self::pct($r['cas_ok'], $r['cas_n']) : null,
                ];
            }
        }

        return [
            'reponses'       => (int) $crit['n'],
            'criteres'       => $criteres,
            'reconnaissance' => $reconnaissance,
            'equipes_code'   => (int) DB::value('SELECT COUNT(*) FROM code_submissions'),
        ];
    }

    private static function pct(int $part, int $total): int
    {
        return $total ? (int) round(100 * $part / $total) : 0;
    }
}
