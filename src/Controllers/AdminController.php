<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database as DB;
use App\Core\Settings;
use App\Core\View;
use App\Models\Participant;
use App\Models\Team;
use App\Services\AiEvaluator;
use App\Services\Conduite;
use App\Services\Importer;
use App\Services\Manuel;
use App\Services\Portrait;
use App\Services\Questionnaire;
use App\Services\Scoring;
use App\Services\Voiture;

final class AdminController
{
    /* ---------- Connexion ---------- */

    public function loginForm(): void
    {
        if (Auth::isAdmin()) {
            redirect('/admin');
        }
        View::render('admin/login', ['title' => 'Animateur', 'admin' => true]);
    }

    public function login(): void
    {
        csrf_check();
        usleep(300000); // ralentit les essais en série
        if (Auth::adminLogin((string) ($_POST['password'] ?? ''))) {
            redirect('/admin');
        }
        flash('error', 'Mot de passe incorrect.');
        redirect('/admin/login');
    }

    public function logout(): void
    {
        csrf_check();
        Auth::adminLogout();
        redirect('/admin/login');
    }

    /* ---------- Tableau de bord ---------- */

    public function dashboard(): void
    {
        Auth::requireAdmin();
        $nb = (int) DB::value('SELECT COUNT(*) FROM participants');
        $done = (int) DB::value('SELECT COUNT(*) FROM questionnaire_results');
        $this->render('admin/dashboard', 'Tableau de bord', [
            'settings'     => Settings::all(),
            'participants' => $nb,
            'done'         => $done,
            'teams'        => (int) DB::value('SELECT COUNT(*) FROM teams'),
            'noTeam'       => (int) DB::value('SELECT COUNT(*) FROM participants WHERE team_id IS NULL'),
            'distribution' => Questionnaire::distribution(),
            'profils'      => Manuel::totalComplete(),
            'voitureCount' => (int) DB::value('SELECT COUNT(*) FROM voiture_scores'),
            'codeCount'    => (int) DB::value('SELECT COUNT(*) FROM code_submissions'),
            'casCount'     => (int) DB::value('SELECT COUNT(*) FROM case_submissions'),
            'casErrors'    => (int) DB::value(
                "SELECT COUNT(*) FROM case_attempts a JOIN case_submissions s ON s.team_id = a.team_id AND s.case_no = a.case_no
                 WHERE a.ai_status <> 'done' AND s.score_override IS NULL"
            ),
            'leaderboard'  => Scoring::leaderboard(),
        ]);
    }

    public function sequences(): void
    {
        Auth::requireAdmin();
        csrf_check();
        foreach (array_keys(Settings::SEQUENCES) as $key) {
            Settings::set($key, isset($_POST['seq'][$key]) ? '1' : '0');
        }
        flash('success', 'Ouverture des séquences mise à jour.');
        redirect('/admin');
    }

    /* ---------- Participants ---------- */

    public function participants(): void
    {
        Auth::requireAdmin();
        $filter = (string) ($_GET['filtre'] ?? '');
        $list = Participant::all();
        if ($filter === 'a-relancer') {
            $list = array_values(array_filter($list, fn ($p) => !$p['dominant']));
        }
        $this->render('admin/participants', 'Participants', [
            'list'    => $list,
            'filter'  => $filter,
            'drivers' => content('drivers'),
            'teams'   => DB::all(
                'SELECT t.id, t.name, t.nickname, t.nickname_at, p.first_name AS nickname_by_first, p.last_name AS nickname_by_last,
                        (SELECT COUNT(*) FROM participants x WHERE x.team_id = t.id) AS members
                 FROM teams t LEFT JOIN participants p ON p.id = t.nickname_by ORDER BY t.name'
            ),
            'old'     => $_SESSION['add_old'] ?? [],
        ]);
        unset($_SESSION['add_old']);
    }

    /** Modifier ou effacer le nom choisi par une équipe (nom vide = retour au nom officiel). */
    public function renameTeam(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $teamId = (int) $id;
        if (!DB::value('SELECT id FROM teams WHERE id = ?', [$teamId])) {
            redirect('/admin/participants');
        }
        $error = Team::rename($teamId, (string) ($_POST['nickname'] ?? ''), null);
        flash($error ? 'error' : 'success', $error ?? 'Nom d’équipe mis à jour.');
        redirect('/admin/equipes#equipe-' . $teamId);
    }

    /* ---------- Équipes ---------- */

    /** Les équipes et leurs membres : déplacer un membre, renommer, créer, supprimer. */
    public function teams(): void
    {
        Auth::requireAdmin();
        $teams = DB::all(
            'SELECT t.id, t.name, t.nickname,
                    (SELECT COUNT(*) FROM code_submissions x WHERE x.team_id = t.id)
                  + (SELECT COUNT(*) FROM manual_entries x WHERE x.team_id = t.id)
                  + (SELECT COUNT(*) FROM case_submissions x WHERE x.team_id = t.id)
                  + (SELECT COUNT(*) FROM voiture_scores x WHERE x.team_id = t.id) AS results
             FROM teams t ORDER BY t.name'
        );
        $points = [];
        foreach (Scoring::leaderboard() as $r) {
            $points[(int) $r['id']] = (int) $r['total'];
        }
        $members = [];
        foreach (DB::all('SELECT id, first_name, last_name, email, team_id FROM participants ORDER BY last_name, first_name') as $p) {
            $members[(int) ($p['team_id'] ?? 0)][] = $p;
        }
        $this->render('admin/equipes', 'Équipes', [
            'teams'   => $teams,
            'points'  => $points,
            'members' => $members,
        ]);
    }

    public function createTeam(): void
    {
        Auth::requireAdmin();
        csrf_check();
        $name = Team::normalize((string) ($_POST['name'] ?? ''));
        $error = Team::checkOfficialName($name, 0);
        if (!$error) {
            DB::run('INSERT INTO teams (name) VALUES (?)', [$name]);
        }
        flash($error ? 'error' : 'success', $error ?? 'Équipe « ' . $name . ' » créée. Vous pouvez maintenant y affecter des participants.');
        redirect('/admin/equipes' . ($error ? '' : '#equipe-' . DB::lastId()));
    }

    /** Renommer le nom officiel (celui de l'import CSV). */
    public function renameOfficial(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $teamId = (int) $id;
        $name = Team::normalize((string) ($_POST['name'] ?? ''));
        $error = DB::value('SELECT id FROM teams WHERE id = ?', [$teamId]) ? Team::checkOfficialName($name, $teamId) : 'Équipe introuvable.';
        if (!$error) {
            DB::run('UPDATE teams SET name = ? WHERE id = ?', [$name, $teamId]);
        }
        flash($error ? 'error' : 'success', $error ?? 'Nom officiel mis à jour.');
        redirect('/admin/equipes#equipe-' . $teamId);
    }

    /** Supprimer une équipe : ses membres deviennent « sans équipe », ses résultats sont effacés (cascade). */
    public function deleteTeam(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $teamId = (int) $id;
        $team = DB::one('SELECT name FROM teams WHERE id = ?', [$teamId]);
        if ($team) {
            $n = DB::run('UPDATE participants SET team_id = NULL WHERE team_id = ?', [$teamId]);
            DB::run('DELETE FROM teams WHERE id = ?', [$teamId]);
            flash('success', 'Équipe « ' . $team['name'] . ' » supprimée' . ($n ? ' ; ' . $n . ' membre(s) désormais sans équipe.' : '.'));
        }
        redirect('/admin/equipes' . (isset($n) && $n ? '#sans-equipe' : ''));
    }

    /** Affecter un participant à une autre équipe (ou à aucune). */
    public function moveParticipant(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $p = DB::one('SELECT id, first_name, last_name, team_id FROM participants WHERE id = ?', [(int) $id]);
        $to = (int) ($_POST['team_id'] ?? 0);
        $team = $to ? DB::one('SELECT id, ' . Team::adminLabelSql() . ' AS label FROM teams t WHERE id = ?', [$to]) : null;
        if (!$p || ($to && !$team)) {
            flash('error', 'Participant ou équipe introuvable.');
            redirect('/admin/equipes');
        }
        DB::run('UPDATE participants SET team_id = ? WHERE id = ?', [$team ? $to : null, $p['id']]);
        flash('success', $p['first_name'] . ' ' . $p['last_name'] . ($team ? ' rejoint « ' . $team['label'] . ' ».' : ' est désormais sans équipe.'));
        $from = (int) ($p['team_id'] ?? 0);
        redirect('/admin/equipes' . ($from ? '#equipe-' . $from : '#sans-equipe'));
    }

    public function addParticipant(): void
    {
        Auth::requireAdmin();
        csrf_check();
        $email = Participant::normalizeEmail((string) ($_POST['email'] ?? ''));
        $first = trim((string) ($_POST['prenom'] ?? ''));
        $last = trim((string) ($_POST['nom'] ?? ''));
        $team = trim((string) ($_POST['equipe'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '') {
            $_SESSION['add_old'] = ['email' => $email, 'prenom' => $first, 'nom' => $last, 'equipe' => $team];
            flash('error', 'Renseignez un email valide, un prénom et un nom.');
            redirect('/admin/participants');
        }
        $r = Importer::upsert($email, $first, $last, $team);
        flash('success', $r === 'created'
            ? $first . ' ' . $last . ' a été ajouté(e).'
            : 'Cet email existait déjà : ' . $first . ' ' . $last . ' a été mis(e) à jour, sans toucher à son questionnaire.');
        redirect('/admin/participants');
    }

    public function import(): void
    {
        Auth::requireAdmin();
        csrf_check();
        $file = $_FILES['csv'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2_000_000) {
            flash('error', 'Fichier manquant ou trop volumineux.');
            redirect('/admin/participants');
        }
        $r = Importer::participants($file['tmp_name']);
        flash($r['created'] + $r['updated'] > 0 ? 'success' : 'error',
            $r['created'] . ' participant(s) créé(s), ' . $r['updated'] . ' mis à jour.' . ($r['errors'] ? ' ' . implode(' ', array_slice($r['errors'], 0, 5)) : ''));
        redirect('/admin/participants');
    }

    public function editParticipant(string $id): void
    {
        Auth::requireAdmin();
        $p = Participant::find((int) $id);
        if (!$p) {
            flash('error', 'Ce participant n’existe plus.');
            redirect('/admin/participants');
        }
        $old = $_SESSION['edit_old'] ?? [];
        unset($_SESSION['edit_old']);
        $this->render('admin/participant_edit', 'Modifier un participant', [
            'nav'      => 'admin/participants',
            'p'        => $p,
            'old'      => $old,
            'teams'    => DB::all('SELECT name FROM teams ORDER BY name'),
            'drivers'  => content('drivers'),
        ]);
    }

    /** Restitution complète du bilan d'un participant, en lecture seule (animateur uniquement). */
    public function bilanParticipant(string $id): void
    {
        Auth::requireAdmin();
        $p = Participant::find((int) $id);
        if (!$p) {
            flash('error', 'Ce participant n’existe plus.');
            redirect('/admin/participants');
        }
        $res = Questionnaire::resultFor((int) $p['id']);
        if (!$res) {
            flash('info', $p['first_name'] . ' ' . $p['last_name'] . ' n’a pas encore rempli son bilan de conduite.');
            redirect('/admin/participants/' . (int) $p['id']);
        }
        View::render('questionnaire/result', [
            'title'     => 'Bilan de ' . $p['first_name'] . ' ' . $p['last_name'],
            'admin'     => true,
            'nav'       => 'admin/participants',
            'adminView' => true,
            'me'        => $p,
            'res'       => $res,
            'drivers'   => content('drivers'),
            'max'       => Questionnaire::maxPerDriver(),
            'min'       => Questionnaire::minPerDriver(),
        ]);
    }

    public function updateParticipant(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $p = Participant::find((int) $id);
        if (!$p) {
            flash('error', 'Ce participant n’existe plus.');
            redirect('/admin/participants');
        }
        $email = Participant::normalizeEmail((string) ($_POST['email'] ?? ''));
        $first = trim((string) ($_POST['prenom'] ?? ''));
        $last = trim((string) ($_POST['nom'] ?? ''));
        $team = trim((string) ($_POST['equipe'] ?? ''));
        $back = '/admin/participants/' . (int) $p['id'];
        $_SESSION['edit_old'] = ['email' => $email, 'prenom' => $first, 'nom' => $last, 'equipe' => $team];
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '') {
            flash('error', 'Renseignez un email valide, un prénom et un nom.');
            redirect($back);
        }
        if (DB::value('SELECT id FROM participants WHERE email = ? AND id <> ?', [$email, $p['id']])) {
            flash('error', 'Cet email est déjà utilisé par un autre participant.');
            redirect($back);
        }
        $teamId = null;
        if ($team !== '') {
            DB::run('INSERT IGNORE INTO teams (name) VALUES (?)', [$team]);
            $teamId = (int) DB::value('SELECT id FROM teams WHERE name = ?', [$team]);
        }
        DB::run('UPDATE participants SET email = ?, first_name = ?, last_name = ?, team_id = ? WHERE id = ?', [$email, $first, $last, $teamId, $p['id']]);
        unset($_SESSION['edit_old']);
        flash('success', $first . ' ' . $last . ' a été mis(e) à jour.');
        redirect('/admin/participants');
    }

    public function deleteParticipant(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        $p = Participant::find((int) $id);
        if ($p) {
            // Le questionnaire est supprimé en cascade ; les saisies d'équipe sont conservées
            DB::run('DELETE FROM participants WHERE id = ?', [$p['id']]);
            flash('success', $p['first_name'] . ' ' . $p['last_name'] . ' a été supprimé(e).');
        }
        redirect('/admin/participants');
    }

    public function resetQuestionnaire(string $id): void
    {
        Auth::requireAdmin();
        csrf_check();
        DB::run('DELETE FROM questionnaire_results WHERE participant_id = ?', [(int) $id]);
        flash('success', 'Questionnaire remis à zéro : le participant peut le refaire.');
        redirect('/admin/participants');
    }

    /* ---------- Séquences ---------- */

    public function code(): void
    {
        Auth::requireAdmin();
        $cfg = content('cartes');
        $subs = DB::all('SELECT c.*, ' . Team::adminLabelSql() . ' AS team_name FROM code_submissions c JOIN teams t ON t.id = c.team_id ORDER BY c.score DESC, t.name');
        // Statistiques par carte : zone choisie par les équipes
        $stats = [];
        foreach ($cfg['cartes'] as $no => $carte) {
            $stats[$no] = ['ok' => 0, 'zones' => array_fill_keys(array_keys($cfg['options']), 0)];
        }
        foreach ($subs as $s) {
            foreach (json_decode($s['placements'], true) as $no => $zone) {
                if (isset($stats[$no]['zones'][$zone])) {
                    $stats[$no]['zones'][$zone]++;
                    if (in_array($zone, $cfg['cartes'][$no]['accepte'], true)) {
                        $stats[$no]['ok']++;
                    }
                }
            }
        }
        $this->render('admin/code', 'L’examen du code', ['subs' => $subs, 'stats' => $stats, 'cfg' => $cfg]);
    }

    public function manuel(): void
    {
        Auth::requireAdmin();
        $teams = DB::all('SELECT t.id, ' . Team::adminLabelSql() . ' AS name FROM teams t ORDER BY t.name');
        $byTeam = [];
        $answers = [];
        foreach ($teams as $t) {
            $entries = Manuel::entries((int) $t['id']);
            $byTeam[] = [
                'name'       => $t['name'],
                'done'       => count(array_filter($entries, fn ($e) => Manuel::isComplete($e))),
                'validation' => Manuel::validation((int) $t['id']),
            ];
            foreach ($entries as $d => $e) {
                if (trim($e['motive'] . $e['crispe']) !== '') {
                    $answers[$d][] = $e + ['team_name' => $t['name'], 'complete' => Manuel::isComplete($e)];
                }
            }
        }
        $this->render('admin/manuel', 'Le manuel du conducteur', [
            'byTeam'    => $byTeam,
            'answers'   => $answers,
            'total'     => Manuel::totalComplete(),
            'drivers'   => content('drivers'),
            'rubriques' => content('manuel')['rubriques'],
        ]);
    }

    public function cas(): void
    {
        Auth::requireAdmin();
        $no = (int) ($_GET['cas'] ?? 0);
        $sql = 'SELECT s.*, ' . Team::adminLabelSql() . ' AS team_name, ' . Scoring::caseScoreSql() . ' AS final_score FROM case_submissions s JOIN teams t ON t.id = s.team_id';
        $subs = $no ? DB::all($sql . ' WHERE s.case_no = ? ORDER BY final_score DESC', [$no]) : DB::all($sql . ' ORDER BY s.case_no, final_score DESC');
        $this->render('admin/cas', 'L’épreuve de conduite', [
            'subs' => $subs, 'cfg' => content('cas')['cas'], 'filter' => $no, 'drivers' => content('drivers'), 'stats' => $this->conduiteStats(),
            'essais' => Conduite::allAttempts(), 'maxEssais' => Conduite::maxAttempts(),
        ]);
    }

    /* ---------- En voiture ! ---------- */

    public function voiture(): void
    {
        Auth::requireAdmin();
        $this->render('admin/voiture', 'En voiture !', [
            'rows' => DB::all(
                'SELECT t.id, ' . Team::adminLabelSql() . ' AS equipe, v.best_score, v.best_level, v.best_distance, v.essais, v.points_override, v.updated_at,
                        ' . Voiture::pointsSql() . ' AS points
                 FROM teams t LEFT JOIN voiture_scores v ON v.team_id = t.id
                 ORDER BY (v.team_id IS NULL), points DESC, v.best_score DESC, t.name'
            ),
            'configured' => Voiture::configured(),
            'max'        => Voiture::maxPoints(),
        ]);
    }

    /** Points de l'animateur pour En voiture ! (vide = retour au calcul automatique). */
    public function voitureOverride(string $team): void
    {
        Auth::requireAdmin();
        csrf_check();
        $teamId = (int) $team;
        $v = trim((string) ($_POST['points'] ?? ''));
        $pts = $v === '' ? null : max(0, min(Voiture::maxPoints(), (int) $v));
        if (DB::value('SELECT id FROM teams WHERE id = ?', [$teamId])) {
            DB::run(
                'INSERT INTO voiture_scores (team_id, points_override) VALUES (?, ?) ON DUPLICATE KEY UPDATE points_override = VALUES(points_override)',
                [$teamId, $pts]
            );
        }
        flash('success', $pts === null ? 'Correction retirée : les points sont calculés depuis le jeu.' : 'Points corrigés.');
        redirect('/admin/voiture');
    }

    public function casOverride(string $team, string $no): void
    {
        Auth::requireAdmin();
        csrf_check();
        $v = trim((string) ($_POST['note'] ?? ''));
        $note = $v === '' ? null : max(0, min((int) content('cas')['max_redaction'], (int) $v));
        DB::run('UPDATE case_submissions SET score_override = ? WHERE team_id = ? AND case_no = ?', [$note, (int) $team, (int) $no]);
        flash('success', $note === null ? 'Note de l’animateur retirée : la note de l’IA s’applique.' : 'Note corrigée.');
        redirect('/admin/cas?cas=' . (int) ($_POST['filtre'] ?? 0));
    }

    public function casRetry(string $team, string $no): void
    {
        Auth::requireAdmin();
        csrf_check();
        @set_time_limit(90);
        $essai = (int) ($_POST['essai'] ?? 0);
        $ok = AiEvaluator::evaluate((int) $team, (int) $no, $essai > 0 ? $essai : null);
        flash($ok ? 'success' : 'error', $ok ? 'Réponse évaluée par l’IA.' : 'L’appel à l’IA a encore échoué : notez la réponse à la main.');
        redirect('/admin/cas?cas=' . (int) ($_POST['filtre'] ?? 0));
    }

    public function casProject(string $team, string $no): void
    {
        Auth::requireAdmin();
        csrf_check();
        DB::run('UPDATE case_submissions SET projected = 1 - projected WHERE team_id = ? AND case_no = ?', [(int) $team, (int) $no]);
        redirect('/admin/cas?cas=' . (int) ($_POST['filtre'] ?? 0));
    }

    /* ---------- Projections (plein écran) ---------- */

    public function projectionCas(): void
    {
        Auth::requireAdmin();
        $rows = DB::all(
            'SELECT s.*, ' . Team::labelSql() . ' AS team_name, ' . Scoring::caseScoreSql() . ' AS final_score
             FROM case_submissions s JOIN teams t ON t.id = s.team_id WHERE s.projected = 1 ORDER BY s.case_no, final_score DESC'
        );
        View::render('pleniere/cas', ['title' => 'Projection', 'rows' => $rows, 'cfg' => content('cas')['cas']], 'pleniere/layout');
    }

    /** Réponses du manuel pour un driver et une rubrique, sans nom d'équipe (9 tirées au hasard). */
    public function projectionManuel(): void
    {
        Auth::requireAdmin();
        $drivers = content('drivers');
        $rubriques = content('manuel')['rubriques'];
        $d = (string) ($_GET['driver'] ?? 'sp');
        $q = (string) ($_GET['q'] ?? 'motive');
        if (!isset($drivers[$d]) || !isset($rubriques[$q])) {
            redirect('/admin/manuel');
        }
        $quotes = DB::all(
            "SELECT $q AS txt FROM manual_entries WHERE driver = ? AND TRIM($q) <> '' ORDER BY RAND() LIMIT 9",
            [$d]
        );
        View::render('pleniere/manuel', [
            'title'     => 'Projection',
            'driver'    => $d,
            'drivers'   => $drivers,
            'q'         => $q,
            'rubriques' => $rubriques,
            'quotes'    => array_column($quotes, 'txt'),
            'count'     => (int) DB::value("SELECT COUNT(*) FROM manual_entries WHERE driver = ? AND TRIM($q) <> ''", [$d]),
        ], 'pleniere/layout');
    }

    /* ---------- Portrait de l'organisation (anonyme, pour la direction du client) ---------- */

    public function portrait(): void
    {
        Auth::requireAdmin();
        $this->render('admin/portrait', 'Portrait de l’organisation', ['portrait' => Portrait::build(), 'drivers' => content('drivers')]);
    }

    /** La route des drivers en plein écran, panneaux révélés un à un (clôture). */
    public function projectionPortrait(): void
    {
        Auth::requireAdmin();
        View::render('pleniere/portrait', ['title' => 'Notre conduite collective', 'portrait' => Portrait::build(), 'drivers' => content('drivers')], 'pleniere/layout');
    }

    /* ---------- Exports et données ---------- */

    public function export(string $type): void
    {
        Auth::requireAdmin();
        $drivers = content('drivers');
        switch ($type) {
            case 'participants.csv':
                $head = ['email', 'prenom', 'nom', 'equipe', 'nom_choisi_par_l_equipe', 'driver_dominant', 'questionnaire_le', 'derniere_connexion'];
                $rows = array_map(fn ($p) => [$p['email'], $p['first_name'], $p['last_name'], $p['team_name'], $p['team_nickname'],
                    $p['dominant'] ? Questionnaire::label($p) : '', $p['questionnaire_done_at'], $p['last_login_at']], Participant::all());
                break;
            case 'scores-questionnaire.csv':
                $head = ['email', 'prenom', 'nom', 'equipe', 'sois_parfait', 'fais_plaisir', 'sois_fort', 'fais_des_efforts', 'depeche_toi', 'driver_principal', 'lecture'];
                $rows = array_map(function ($r) {
                    $prof = Questionnaire::profile(Questionnaire::scoresFromRow($r));
                    $lecture = $prof['faible'] ? 'aucun driver déterminant' : ($prof['egalite'] ? 'égalité' : ($prof['secondaires'] ? 'profil combiné' : 'driver net'));
                    return [$r['email'], $r['first_name'], $r['last_name'], $r['equipe'], $r['score_sp'], $r['score_fp'], $r['score_sf'], $r['score_fe'], $r['score_dt'],
                        Questionnaire::label($r), $lecture];
                }, DB::all(
                    'SELECT p.email, p.first_name, p.last_name, ' . Team::adminLabelSql() . ' AS equipe, r.score_sp, r.score_fp, r.score_sf, r.score_fe, r.score_dt
                     FROM questionnaire_results r JOIN participants p ON p.id = r.participant_id LEFT JOIN teams t ON t.id = p.team_id ORDER BY p.last_name'
                ));
                break;
            case 'classement.csv':
                $head = ['rang', 'equipe', 'equipe_officielle', 'en_voiture', 'examen_du_code', 'manuel_du_conducteur', 'epreuve_de_conduite', 'total'];
                $rows = [];
                foreach (Scoring::leaderboard() as $i => $r) {
                    $rows[] = [$i + 1, $r['name'], $r['official'], $r['voiture'], $r['code'], $r['manuel'], $r['conduite'], $r['total']];
                }
                break;
            case 'cas.csv':
                $head = ['situation', 'equipe', 'essais', 'essai_retenu', 'reponse_retenue', 'driver_choisi', 'driver_identifie', 'note_ia_sur_5', 'note_animateur_sur_5', 'note_finale_sur_6', 'ce_qui_fonctionne', 'pour_aller_plus_loin', 'statut_ia'];
                $rows = array_map(fn ($r) => [$r['case_no'], $r['equipe'], $r['attempts'], $r['best_attempt'], $r['answer'], $drivers[$r['driver_guess']]['nom'] ?? '', $r['driver_ok'] ? 'oui' : 'non',
                    $r['ai_score'], $r['score_override'], $r['final'], $r['feedback_ok'], $r['feedback_more'], $r['ai_status']], DB::all(
                    'SELECT s.case_no, ' . Team::adminLabelSql() . ' AS equipe, s.attempts, s.best_attempt, s.answer, s.driver_guess, s.driver_ok, s.ai_score, s.score_override, ' . Scoring::caseScoreSql() . ' AS final, s.feedback_ok, s.feedback_more, s.ai_status
                     FROM case_submissions s JOIN teams t ON t.id = s.team_id ORDER BY s.case_no, t.name'
                ));
                break;
            case 'manuel.csv':
                $head = ['equipe', 'driver', 'ce_qui_le_motive', 'ce_qui_le_crispe', 'profil_renseigne', 'manuel_valide'];
                $rows = [];
                foreach (DB::all(
                    'SELECT ' . Team::adminLabelSql() . ' AS equipe, m.driver, m.motive, m.crispe, (v.team_id IS NOT NULL) AS valide
                     FROM manual_entries m JOIN teams t ON t.id = m.team_id LEFT JOIN manual_validations v ON v.team_id = m.team_id
                     ORDER BY t.name, FIELD(m.driver, \'sp\', \'fp\', \'sf\', \'fe\', \'dt\')'
                ) as $r) {
                    $rows[] = [$r['equipe'], $drivers[$r['driver']]['nom'] ?? $r['driver'], $r['motive'], $r['crispe'],
                        Manuel::isComplete($r) ? 'oui' : 'non', $r['valide'] ? 'oui' : 'non'];
                }
                break;
            default:
                http_response_code(404);
                exit('Export inconnu');
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="permis-' . $type . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM pour Excel
        fputcsv($out, $head, ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, $row, ';', '"', '');
        }
        fclose($out);
        exit;
    }

    public function dataPage(): void
    {
        Auth::requireAdmin();
        $this->render('admin/donnees', 'Données', []);
    }

    public function purge(): void
    {
        Auth::requireAdmin();
        csrf_check();
        if (trim((string) ($_POST['confirm'] ?? '')) !== 'SUPPRIMER') {
            flash('error', 'Tapez SUPPRIMER en majuscules pour confirmer.');
            redirect('/admin/donnees');
        }
        $scope = (string) ($_POST['scope'] ?? 'epreuves');
        $pdo = DB::pdo();
        $pdo->exec('DELETE FROM voiture_scores');
        $pdo->exec('DELETE FROM case_attempts');
        $pdo->exec('DELETE FROM case_submissions');
        $pdo->exec('DELETE FROM code_submissions');
        $pdo->exec('DELETE FROM manual_entries');
        $pdo->exec('DELETE FROM manual_validations');
        $pdo->exec('UPDATE teams SET nickname = NULL, nickname_by = NULL, nickname_at = NULL');
        if ($scope === 'tout') {
            $pdo->exec('DELETE FROM questionnaire_results');
            $pdo->exec('DELETE FROM participants');
            $pdo->exec('DELETE FROM teams');
        }
        flash('success', $scope === 'tout' ? 'Toutes les données ont été supprimées.' : 'Les données des épreuves ont été supprimées (questionnaires et participants conservés).');
        redirect('/admin/donnees');
    }

    /** Statistiques de débrief par situation : réponses, note moyenne, driver identifié, réussite par critère. */
    private function conduiteStats(): array
    {
        $rows = DB::all(
            'SELECT case_no, COUNT(*) AS n, AVG(attempts) AS essais, AVG(' . Scoring::caseScoreSql() . ') AS moyenne, AVG(driver_ok) AS driver,
                    AVG(crit_accueil) AS accueil, AVG(crit_valorise) AS valorise, AVG(crit_permission) AS permission,
                    AVG(crit_cadre) AS cadre, AVG(crit_piege) AS piege
             FROM case_submissions GROUP BY case_no'
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['case_no']] = $r;
        }
        return $out;
    }

    private function render(string $view, string $title, array $data): void
    {
        View::render($view, $data + ['title' => $title, 'admin' => true, 'wide' => true, 'nav' => $view]);
    }
}
