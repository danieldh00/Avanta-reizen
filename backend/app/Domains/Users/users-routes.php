<?php

use App\Domains\Users\AcceptInviteController;
use App\Domains\Users\ActiveAdminController;
use App\Domains\Users\ChangeUserEmailController;
use App\Domains\Users\UserController;
use Illuminate\Support\Facades\Route;

// User management: only with the right `gebruikers`. Every change is audited (UserManager).
Route::middleware(['auth:sanctum', 'can:gebruikers', 'throttle:users'])
    ->prefix('gebruikers')
    ->name('users.')
    ->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::patch('/{user}', [UserController::class, 'update'])->whereUuid('user')->name('update');
        Route::put('/{user}/e-mailadres', ChangeUserEmailController::class)->whereUuid('user')->name('email');
        Route::post('/{user}/blokkeren', [UserController::class, 'block'])->whereUuid('user')->name('block');
        Route::post('/{user}/deblokkeren', [UserController::class, 'unblock'])->whereUuid('user')->name('unblock');
        Route::post('/{user}/tweestapsverificatie-uitzetten', [UserController::class, 'resetTwoFactor'])->whereUuid('user')->name('two-factor-reset');
        Route::post('/{user}/uitnodiging', [UserController::class, 'resendInvite'])->whereUuid('user')->name('invite');
    });

// Accepting an invitation: public (the token in the mail is the proof), with its own limit. It
// also works while someone is logged in in the same browser: the link belongs to the account in the mail.
Route::post('/auth/uitnodiging', AcceptInviteController::class)
    ->middleware('throttle:invite-accept')
    ->name('users.accept-invite');

// The existing app keeps a copied user list for its own Beheer (updates, backups). It asks here, with the shared site
// token, whether someone still is an active administrator. A limit of its own: visitors of the site cannot use it up.
Route::post('/public/beheerder-actief', ActiveAdminController::class)
    ->middleware('throttle:active-admin')
    ->name('users.active-admin');
