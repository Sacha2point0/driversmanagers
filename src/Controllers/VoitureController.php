<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database as DB;
use App\Core\Gate;
use App\Core\Settings;
use App\Core\View;
use App\Services\Voiture;

/** « En voiture ! » : passage vers le jeu (laissez-passer) et réception des scores envoyés par le jeu. */
final class VoitureController
{
    /** Le participant monte dans la voiture de son équipe. */
    public function go(): void
    {
        $me = Auth::requireParticipant();
        Gate::requireOpen('voiture_open');
        Gate::requireTeam($me);
        if (!Voiture::configured()) {
            View::render('layout/error', [
                'title'   => 'Jeu indisponible',
                'message' => 'Le jeu n’est pas encore relié à l’application. Signalez-le à l’équipe d’animation.',
            ]);
            return;
        }
        header('Location: ' . Voiture::ticketUrl($me, (string) ($me['team_label'] ?: 'Mon équipe')));
        exit;
    }

    /** Le jeu demande si la séquence est ouverte : fermée, on ne peut plus démarrer ni relancer. */
    public function state(): void
    {
        json_response(['ouvert' => Settings::isOpen('voiture_open')]);
    }

    /**
     * Appelé par le serveur du jeu à la fin de chaque partie d'équipe.
     * Corps JSON, signé si jeu.secret est renseigné (en-tête X-Signature = HMAC-SHA256 hexadécimal du corps).
     */
    public function score(): void
    {
        if (!Voiture::configured()) {
            json_response(['erreur' => 'Jeu non configuré.'], 503);
        }
        $body = (string) file_get_contents('php://input');
        $sig = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '');
        if ($body === '' || (Voiture::signed() && !hash_equals(Voiture::sign($body), $sig))) {
            json_response(['erreur' => 'Signature invalide.'], 403);
        }
        $d = json_decode($body, true);
        if (!is_array($d) || (Voiture::signed() && abs(time() - (int) ($d['ts'] ?? 0)) > 600)) {
            json_response(['erreur' => 'Requête périmée.'], 400);
        }
        $teamId = (int) ($d['t'] ?? 0);
        if (!DB::value('SELECT id FROM teams WHERE id = ?', [$teamId])) {
            json_response(['erreur' => 'Équipe inconnue.'], 404);
        }
        // Séquence fermée : le score est figé.
        if (!Settings::isOpen('voiture_open')) {
            json_response(['ok' => false, 'raison' => 'Séquence fermée : score non pris en compte.'], 409);
        }
        Voiture::record($teamId, max(0, (int) ($d['score'] ?? 0)), max(1, min(99, (int) ($d['niveau'] ?? 1))), max(0, (int) ($d['distance'] ?? 0)));
        json_response(['ok' => true, 'points' => Voiture::points(Voiture::forTeam($teamId))]);
    }
}
