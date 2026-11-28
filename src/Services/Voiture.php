<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database as DB;

/**
 * « En voiture ! » : le jeu d'équipage sur téléphone (dépôt séparé jeudrivers, serveur Node.js).
 *
 * L'appli remet à chaque participant un laissez-passer qui indique au jeu son prénom et son équipe.
 * En fin de partie, le jeu renvoie le score de l'équipe. Seul le meilleur essai est gardé.
 *
 * Clé partagée facultative (jeu.secret = PERMIS_SECRET du jeu) : Sacha y a renoncé le 28/11/2026
 * (pas d'enjeu de triche avec ce public). Si elle est renseignée des deux côtés, laissez-passer et
 * scores sont signés (HMAC-SHA256) et vérifiés ; vide des deux côtés, rien n'est signé.
 *
 * Points au classement : 1 point par niveau franchi (niveau atteint − 1), plafonnés à points.voiture_max.
 */
final class Voiture
{
    /** Durée de validité d'un laissez-passer (secondes). */
    private const VALIDITE = 12 * 3600;

    public static function maxPoints(): int
    {
        return (int) Config::get('points.voiture_max', 10);
    }

    public static function configured(): bool
    {
        return self::gameUrl() !== '';
    }

    public static function signed(): bool
    {
        return self::secret() !== '';
    }

    /** Adresse du site du jeu, sans être obligé de la mettre dans config.php. */
    public const URL_PAR_DEFAUT = 'https://jeudrivers.onrender.com';

    public static function gameUrl(): string
    {
        return rtrim((string) (Config::get('jeu.url') ?: self::URL_PAR_DEFAUT), '/');
    }

    private static function secret(): string
    {
        return (string) Config::get('jeu.secret', '');
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, self::secret());
    }

    /** Adresse du jeu avec le laissez-passer du participant (dans le fragment : jamais envoyé dans les journaux). */
    public static function ticketUrl(array $me, string $teamLabel): string
    {
        $payload = self::b64(json_encode([
            'v'   => 1,
            'p'   => (int) $me['id'],
            'n'   => (string) $me['first_name'],
            't'   => (int) $me['team_id'],
            'e'   => $teamLabel,
            'a'   => self::appUrl(),
            'exp' => time() + self::VALIDITE,
        ], JSON_UNESCAPED_UNICODE));
        $sig = self::signed() ? '.' . self::b64(hash_hmac('sha256', $payload, self::secret(), true)) : '';
        return self::gameUrl() . '/#jeton=' . $payload . $sig;
    }

    /** URL absolue de l'appli (pour le retour à « Mon espace » et l'envoi des scores). */
    private static function appUrl(): string
    {
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
            || ($_SERVER['SERVER_PORT'] ?? '') === '443';
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(url(''), '/');
    }

    /** Points au classement, en SQL (table voiture_scores, alias v). */
    public static function pointsSql(string $a = 'v'): string
    {
        return "COALESCE($a.points_override, LEAST(" . self::maxPoints() . ", GREATEST(COALESCE($a.best_level, 1) - 1, 0)))";
    }

    public static function points(?array $row): int
    {
        if (!$row) {
            return 0;
        }
        if ($row['points_override'] !== null) {
            return (int) $row['points_override'];
        }
        return min(self::maxPoints(), max(0, (int) $row['best_level'] - 1));
    }

    public static function forTeam(int $teamId): ?array
    {
        return DB::one('SELECT * FROM voiture_scores WHERE team_id = ?', [$teamId]);
    }

    /** Enregistre un essai terminé ; garde le meilleur score. */
    public static function record(int $teamId, int $score, int $level, int $distance): void
    {
        // L'ordre des affectations compte : best_score est mis à jour en dernier.
        DB::run(
            'INSERT INTO voiture_scores (team_id, best_score, best_level, best_distance, essais) VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE
               best_level    = IF(VALUES(best_score) > best_score, VALUES(best_level), best_level),
               best_distance = IF(VALUES(best_score) > best_score, VALUES(best_distance), best_distance),
               best_score    = GREATEST(best_score, VALUES(best_score)),
               essais        = essais + 1',
            [$teamId, $score, $level, $distance]
        );
    }
}
