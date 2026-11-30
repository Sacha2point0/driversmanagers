<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database as DB;

/**
 * Essais de l'épreuve de conduite (30/11/2026) : 3 essais par situation, la meilleure note est retenue.
 *
 * case_attempts garde chaque essai ; case_submissions garde la réponse retenue (copie du meilleur essai),
 * lue par le classement, la projection, le portrait et les exports.
 * Un essai dont l'évaluation a échoué ne compte pas : le suivant le remplace.
 * Le corrigé (réponse possible, « à retenir », bon driver) n'est montré qu'une fois la situation close :
 * l'équipe a gardé sa note, a utilisé tous ses essais, ou l'animateur a noté à la main.
 */
final class Conduite
{
    /** Au-delà, un essai resté « en attente » est considéré comme échoué (appel interrompu). */
    private const PENDING_MAX_SECONDS = 150;

    private const COPY = ['answer', 'ai_status', 'ai_raw', 'driver_guess', 'driver_ok', 'crit_accueil', 'crit_valorise',
        'crit_permission', 'crit_cadre', 'crit_piege', 'ai_score', 'feedback_ok', 'feedback_more', 'alert', 'submitted_by', 'submitted_at'];

    public static function maxAttempts(): int
    {
        return max(1, (int) (content('cas')['essais'] ?? 3));
    }

    /** Tous les essais d'une situation, du premier au dernier (avec un indicateur « bloqué » pour les attentes trop longues). */
    public static function attempts(int $teamId, int $caseNo): array
    {
        return DB::all(
            'SELECT a.*, (COALESCE(a.ai_score, 0) + a.driver_ok) AS total,
                    (a.ai_status = \'pending\' AND a.submitted_at < NOW() - INTERVAL ' . self::PENDING_MAX_SECONDS . ' SECOND) AS stale
             FROM case_attempts a WHERE a.team_id = ? AND a.case_no = ? ORDER BY a.attempt_no',
            [$teamId, $caseNo]
        );
    }

    /** Essais de toutes les situations, groupés par équipe puis par situation (pour l'admin). */
    public static function allAttempts(): array
    {
        $out = [];
        foreach (DB::all('SELECT a.*, (COALESCE(a.ai_score, 0) + a.driver_ok) AS total FROM case_attempts a ORDER BY a.attempt_no') as $a) {
            $out[(int) $a['team_id']][(int) $a['case_no']][] = $a;
        }
        return $out;
    }

    /** Situation close : plus d'essai possible, corrigé visible. */
    public static function isClosed(?array $submission, array $attempts): bool
    {
        if (!$submission) {
            return false;
        }
        if ((int) $submission['closed'] === 1 || $submission['score_override'] !== null) {
            return true;
        }
        $last = end($attempts) ?: null;
        return count($attempts) >= self::maxAttempts() && $last && $last['ai_status'] === 'done';
    }

    /**
     * Enregistre un essai. Renvoie le numéro de l'essai à évaluer, ou un message d'erreur (string).
     * $expected : numéro d'essai affiché dans le formulaire, pour ne pas compter deux fois
     * la même tentative si deux membres de l'équipe envoient en même temps.
     */
    public static function record(int $teamId, int $caseNo, string $answer, string $guess, int $driverOk, int $by, int $expected): int|string
    {
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $sub = DB::one('SELECT * FROM case_submissions WHERE team_id = ? AND case_no = ? FOR UPDATE', [$teamId, $caseNo]);
            if (!$sub) {
                if ($expected !== 1) {
                    $pdo->rollBack();
                    return 'La page n’était plus à jour : vérifiez la situation avant de renvoyer.';
                }
                DB::run(
                    'INSERT INTO case_submissions (team_id, case_no, answer, attempts, best_attempt, driver_guess, driver_ok, submitted_by) VALUES (?, ?, ?, 1, 1, ?, ?, ?)',
                    [$teamId, $caseNo, $answer, $guess, $driverOk, $by]
                );
                DB::run(
                    'INSERT INTO case_attempts (team_id, case_no, attempt_no, answer, driver_guess, driver_ok, submitted_by) VALUES (?, ?, 1, ?, ?, ?, ?)',
                    [$teamId, $caseNo, $answer, $guess, $driverOk, $by]
                );
                $pdo->commit();
                return 1;
            }

            $attempts = self::attempts($teamId, $caseNo);
            if (self::isClosed($sub, $attempts)) {
                $pdo->rollBack();
                return 'Cette situation est terminée pour votre équipe : la meilleure note est retenue.';
            }
            $last = end($attempts) ?: null;
            if ($last && $last['ai_status'] === 'pending' && !$last['stale']) {
                $pdo->rollBack();
                return 'L’examinateur lit encore la réponse précédente : patientez quelques secondes puis rechargez la page.';
            }
            // Un essai non évalué (échec de l'IA) ne compte pas : le nouvel envoi le remplace.
            $redo = $last && ($last['ai_status'] === 'error' || $last['stale']);
            $no = $redo ? (int) $last['attempt_no'] : count($attempts) + 1;
            if ($no !== $expected) {
                $pdo->rollBack();
                return 'Un autre membre de votre équipe vient d’envoyer un essai : voici la page à jour.';
            }
            if ($no > self::maxAttempts()) {
                $pdo->rollBack();
                return 'Votre équipe a utilisé ses ' . self::maxAttempts() . ' essais.';
            }
            if ($redo) {
                DB::run(
                    "UPDATE case_attempts SET answer = ?, driver_guess = ?, driver_ok = ?, submitted_by = ?, submitted_at = NOW(), ai_status = 'pending', ai_raw = NULL,
                       crit_accueil = NULL, crit_valorise = NULL, crit_permission = NULL, crit_cadre = NULL, crit_piege = NULL,
                       ai_score = NULL, feedback_ok = NULL, feedback_more = NULL, alert = NULL
                     WHERE team_id = ? AND case_no = ? AND attempt_no = ?",
                    [$answer, $guess, $driverOk, $by, $teamId, $caseNo, $no]
                );
            } else {
                DB::run(
                    'INSERT INTO case_attempts (team_id, case_no, attempt_no, answer, driver_guess, driver_ok, submitted_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$teamId, $caseNo, $no, $answer, $guess, $driverOk, $by]
                );
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        self::retain($teamId, $caseNo);
        return $no;
    }

    /** L'équipe garde sa meilleure note : plus d'essai, le corrigé s'affiche. */
    public static function close(int $teamId, int $caseNo): void
    {
        DB::run('UPDATE case_submissions SET closed = 1 WHERE team_id = ? AND case_no = ?', [$teamId, $caseNo]);
    }

    /**
     * Recopie le meilleur essai dans case_submissions : note la plus haute (rédaction + driver),
     * à égalité un essai évalué, puis le plus récent.
     */
    public static function retain(int $teamId, int $caseNo): void
    {
        $best = DB::one(
            "SELECT * FROM case_attempts WHERE team_id = ? AND case_no = ?
             ORDER BY (COALESCE(ai_score, 0) + driver_ok) DESC, (ai_status = 'done') DESC, attempt_no DESC LIMIT 1",
            [$teamId, $caseNo]
        );
        if (!$best) {
            return;
        }
        $set = implode(', ', array_map(fn ($c) => "$c = ?", self::COPY));
        DB::run(
            "UPDATE case_submissions SET $set, best_attempt = ?,
                attempts = (SELECT COUNT(*) FROM case_attempts a WHERE a.team_id = ? AND a.case_no = ?)
             WHERE team_id = ? AND case_no = ?",
            array_merge(array_map(fn ($c) => $best[$c], self::COPY), [$best['attempt_no'], $teamId, $caseNo, $teamId, $caseNo])
        );
    }
}
