<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\View;
use App\Services\Manuel;
use App\Services\Scoring;

/** Écran projeté en plénière : classement des équipes, actualisé automatiquement. */
final class PleniereController
{
    public function index(): void
    {
        View::render('pleniere/index', [
            'title'   => 'Classement',
            'refresh' => (int) Config::get('pleniere_refresh', 10),
            // Premier affichage calculé côté serveur : le classement s'affiche même si le JavaScript échoue
            'teams'   => array_map(fn ($r) => ['name' => $r['name'], 'total' => $r['total']], Scoring::leaderboard()),
            'profils' => Manuel::totalComplete(),
        ], 'pleniere/layout');
    }

    public function data(): void
    {
        json_response([
            'teams'      => array_map(fn ($r) => ['name' => $r['name'], 'total' => $r['total']], Scoring::leaderboard()),
            'profils'    => Manuel::totalComplete(),
        ]);
    }
}
