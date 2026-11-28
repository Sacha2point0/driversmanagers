<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database as DB;
use App\Core\Settings;
use App\Core\View;
use App\Models\Participant;
use App\Models\Team;
use App\Services\Manuel;
use App\Services\Scoring;

final class EspaceController
{
    public function index(): void
    {
        $me = Auth::requireParticipant();
        $teamId = (int) ($me['team_id'] ?? 0);

        $code = $teamId ? DB::one(
            'SELECT c.score, c.submitted_at, p.first_name FROM code_submissions c LEFT JOIN participants p ON p.id = c.submitted_by WHERE c.team_id = ?',
            [$teamId]
        ) : null;
        $casDone = $teamId ? (int) DB::value('SELECT COUNT(*) FROM case_submissions WHERE team_id = ?', [$teamId]) : 0;

        $anyEpreuveOpen = Settings::isOpen('voiture_open') || Settings::isOpen('code_open') || Settings::isOpen('manuel_open') || Settings::isOpen('cas_open');

        View::render('espace/index', [
            'title'      => 'Mon espace',
            'me'         => $me,
            'teamInfo'   => $teamId ? DB::one('SELECT t.nickname, t.nickname_at, p.first_name AS by_first FROM teams t LEFT JOIN participants p ON p.id = t.nickname_by WHERE t.id = ?', [$teamId]) : null,
            'teammates'  => $teamId ? Participant::teammates($teamId) : [],
            'voiture'    => $teamId ? \App\Services\Voiture::forTeam($teamId) : null,
            'code'       => $code,
            'manuel'     => $teamId ? Manuel::completeCount($teamId) : 0,
            'manuelOk'   => $teamId ? (bool) Manuel::validation($teamId) : false,
            'casDone'    => $casDone,
            'team'       => ($teamId && $anyEpreuveOpen) ? Scoring::teamTotal($teamId) : null,
            'open'       => array_map(fn ($k) => Settings::isOpen($k), array_combine(array_keys(Settings::SEQUENCES), array_keys(Settings::SEQUENCES))),
        ]);
    }

    /** Un membre de l'équipe choisit ou modifie le nom de son équipe. */
    public function teamName(): void
    {
        csrf_check();
        $me = Auth::requireParticipant();
        $teamId = (int) ($me['team_id'] ?? 0);
        if (!$teamId) {
            redirect('/espace');
        }
        $nickname = Team::normalize((string) ($_POST['nickname'] ?? ''));
        if ($nickname === '') {
            flash('error', 'Écrivez un nom pour votre équipe.');
            redirect('/espace');
        }
        $error = Team::rename($teamId, $nickname, (int) $me['id']);
        flash($error ? 'error' : 'success', $error ?? 'Votre équipe s’appelle désormais « ' . $nickname . ' ».');
        redirect('/espace');
    }
}
