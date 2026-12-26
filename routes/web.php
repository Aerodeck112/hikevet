<?php

use App\Http\Controllers\Site\PageController;
use App\Support\Vitim;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');

// Panoul VITIM AI: adresa de comenzi semnate (remedieri SEO) și /llms.txt. Fără cod de conectare nu face nimic.
Vitim::routes();

require __DIR__.'/site.php';

// Ultima ruta: servicii, articole si pagini, cu slug-urile de prim nivel din WordPress.
Route::get('/{slug}', [PageController::class, 'show'])->where('slug', '(?!install$)[a-z0-9\-]+')->name('page');

// Adresele necunoscute trec si ele prin middleware-ul web, ca redirecturile 301 pe mai multe segmente sa functioneze.
Route::fallback(fn () => abort(404));
