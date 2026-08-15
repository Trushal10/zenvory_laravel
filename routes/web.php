<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes — the Vue single-page app
|--------------------------------------------------------------------------
|
| The Vue Router owns every URL the React Router used to: the marketing pages
| (/, /about, /contact, /pricing, /guides, /tools/shipping-label-cropper), the
| auth screens (/login, /register, /forgot, /reset-password, /accept-invite)
| and the whole /admin tree. Laravel serves the same shell for all of them and
| lets the router decide, so a hard refresh or a pasted deep link lands exactly
| where it did before.
|
| `where` excludes /api and Laravel's own /up health check from the catch-all,
| so an unknown API path still answers the JSON 404 from bootstrap/app.php
| rather than being handed the HTML shell.
*/

Route::get('/{any}', fn () => view('app'))
    ->where('any', '^(?!api($|/)|up$).*$');
