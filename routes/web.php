<?php

use Illuminate\Support\Facades\Route;
use Nfgarching\Share\Http\UploadDownloadController;
use Nfgarching\Share\Livewire\ShareComposer;

// Übersicht aller Sendungen über das Download-Portal
Route::middleware(['web', 'auth'])
    ->prefix(config('nfshare.route_prefix', 'nfshare'))
    ->group(function () {
        Route::view('/', 'nfshare::pages.index')->name('nfshare.index');

        // Bereitstellen/Anfordern als Seite (iframe-Modal, Popup oder Tab), vorbelegt über Query-Parameter
        Route::get('compose', ShareComposer::class)->name('nfshare.compose');

        // Abgeholte Uploads, die auf einer Disk liegen (ohne nfgarching/files)
        Route::get('eingang/{upload}', [UploadDownloadController::class, 'show'])
            ->whereNumber('upload')->name('nfshare.upload.download');
    });
