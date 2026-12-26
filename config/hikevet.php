<?php

use App\Services\Flow\Alerts\FcmAlertChannel;

return [
    // Versiunea platformei, afisata in admin si verificata de sistemul de actualizari.
    'version' => '0.9.1',

    // HiKeVet Flow: canale suplimentare pentru alertele echipei (clase care implementeaza AlertChannel).
    // Alertele se salveaza mereu in baza de date si apar in aplicatia /flux; Firebase le trimite pe telefoanele
    // Android (oprit cat timp lipsesc fisierele Firebase). Aici se va adauga si adaptorul pentru ecusoane.
    'flow_alert_channels' => [FcmAlertChannel::class],

    // Firebase pentru notificarile push ale aplicatiei Android. Fisierele se pot incarca si din admin
    // (Flux clinic → Telefoane echipă); aici doar caile, daca fisierele sunt puse pe server in alt loc.
    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'android_config' => env('FIREBASE_ANDROID_CONFIG'),
    ],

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
