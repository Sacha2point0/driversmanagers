<?php
/**
 * Copiez ce fichier en config/config.php et renseignez vos valeurs.
 * config/config.php est exclu de Git (.gitignore) : la clé d'API et les mots de passe n'y sont jamais versionnés.
 */
return [
    'app' => [
        'name'     => 'Le permis de manager',
        'client'   => 'Sogea-Satom',
        // URL de base, sans barre finale. Laisser '' si l'application est à la racine du (sous-)domaine.
        'base_url' => '',
        'debug'    => false,
        'timezone' => 'Europe/Paris',
    ],

    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'u000000000_permis',
        'user'     => 'u000000000_permis',
        'password' => 'CHANGER_MOI',
    ],

    // Espace animateur : générez le hash avec
    //   php -r "echo password_hash('votre-mot-de-passe', PASSWORD_DEFAULT), PHP_EOL;"
    'admin' => [
        'password_hash' => '',
    ],

    // API Claude (Anthropic) pour l'évaluation des cas
    'ai' => [
        'api_key'     => '',                    // sk-ant-...
        'model'       => 'claude-sonnet-5-5',   // vérifier le nom du modèle sur docs.claude.com
        'timeout'     => 60,                    // secondes
        'max_tokens'  => 4000,                  // minimum 4000 : le raisonnement du modèle compte dedans
        'effort'      => 'low',                 // effort de raisonnement : low, medium, high
    ],

    // Jeu « En voiture ! » (dépôt jeudrivers, site Node.js séparé)
    'jeu' => [
        'url'    => '',   // vide = https://jeudrivers.onrender.com ; à renseigner seulement pour une autre adresse (tests locaux)
        // Facultatif : clé partagée avec le jeu (variable PERMIS_SECRET du site Node), pour signer
        // laissez-passer et scores. Vide ici ET côté jeu = pas de signature.
        'secret' => '',
    ],

    // Points de permis
    'points' => [
        'manuel'      => 1,    // par profil de driver renseigné dans le manuel du conducteur (à l'équipe)
        'voiture_max' => 10,   // En voiture ! : 1 point par niveau franchi au meilleur essai, plafonné
    ],

    // Rafraîchissement de l'écran plénière (secondes)
    'pleniere_refresh' => 10,
];
