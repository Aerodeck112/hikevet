<?php

return [
    // Versiunea platformei, afisata in admin si verificata de sistemul de actualizari.
    'version' => '0.9.0',

    // HiKeVet Flow: canale suplimentare pentru alertele echipei (clase care implementeaza AlertChannel).
    // Alertele se salveaza mereu in baza de date si apar in aplicatia /flux; in etapa 2 se adauga aici
    // notificarile push (Firebase) pentru telefoanele Android, apoi adaptorul pentru ecusoane.
    'flow_alert_channels' => [],

    // Copia directorului wp-content/uploads folosita la importul documentelor (optional).
    'wp_uploads_path' => env('WP_UPLOADS_PATH'),

    // Cheia publica Ed25519 (base64) cu care sunt semnate pachetele de actualizare.
    'update_public_key' => env('HIKEVET_UPDATE_PUBLIC_KEY', ''),

    // In afara productiei aplicatia se considera instalata (dezvoltare, teste automate).
    'assume_installed' => env('APP_ENV', 'production') !== 'production',
    'install_lock' => null,
    'install_env_path' => null,

    // Folosit doar de testele automate, pentru a aplica o actualizare intr-un director de proba.
    'update_base_path' => null,
];
