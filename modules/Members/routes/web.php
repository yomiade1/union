<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Members\Http\Controllers\CardController;
use Modules\Members\Http\Controllers\ConfirmController;
use Modules\Members\Http\Controllers\ConsentsController;
use Modules\Members\Http\Controllers\ContactController;
use Modules\Members\Http\Controllers\FamilyController;
use Modules\Members\Http\Controllers\Join\ConsentController;
use Modules\Members\Http\Controllers\Join\ProveController;
use Modules\Members\Http\Controllers\Join\ResultController;
use Modules\Members\Http\Controllers\Join\UnionController;
use Modules\Members\Http\Controllers\PrivacyController;
use Modules\Members\Http\Controllers\ReferralController;
use Modules\Members\Http\Controllers\TabController;
use Modules\Members\Http\Controllers\WelcomeController;

// Welcome and language (prototype "Welcome and language"). Signed-in people go to /app.
Route::get('/welcome', WelcomeController::class)->middleware(['offline.clear', 'guest'])->name('members.welcome');

// Invite links (S3.19): the same redirect for every code, so codes cannot be tested.
Route::get('/j/{code}', [ReferralController::class, 'open'])->where('code', '[0-9A-HJKMNP-TV-Z]{8}')
    ->middleware('throttle:referral-open')->name('members.referral.open');

// The member app's five tabs (prototype tab bar). M3 fills them.
Route::middleware('member-app')->group(function (): void {
    // A person with no member record is sent to the union picker (S3.11).
    Route::get('/app', [TabController::class, 'home'])->middleware('member.joined')->name('members.home');
    Route::get('/app/deals', [TabController::class, 'deals'])->name('members.deals');
    Route::get('/app/card', [CardController::class, 'show'])->name('members.card');
    // The saved card (S3.14; S3.15's service worker caches it): confirmed members only, 404 for anyone else.
    Route::get('/app/card/offline', [CardController::class, 'offline'])->name('members.card.offline');
    Route::get('/app/wallet', [TabController::class, 'wallet'])->name('members.wallet');
    Route::get('/app/me', [TabController::class, 'me'])->name('members.me');

    // Family members (S3.18, MEM-05): confirmed members only; a family member gets 403.
    Route::middleware('member.verified')->group(function (): void {
        Route::get('/app/me/family', [FamilyController::class, 'index'])->name('members.family');
        Route::post('/app/me/family', [FamilyController::class, 'store'])->name('members.family.store');
        Route::post('/app/me/family/{dependant}/remove', [FamilyController::class, 'remove'])->name('members.family.remove');
        // Referrals (S3.19, MEM-07): 404 while referrals are off.
        Route::get('/app/me/invite', [ReferralController::class, 'invite'])->name('members.invite');
    });

    // Privacy (S3.20, MEM-08): message choices, Your data and "Check it's you". Open to every signed-in person.
    Route::get('/app/me/messages', [ConsentsController::class, 'show'])->name('members.consents');
    Route::post('/app/me/messages', [ConsentsController::class, 'store'])->name('members.consents.store');
    Route::get('/app/me/data', [PrivacyController::class, 'show'])->name('members.privacy');
    Route::get('/app/me/data/who', [PrivacyController::class, 'who'])->name('members.privacy.who');
    Route::post('/app/me/data/export', [PrivacyController::class, 'export'])->name('members.privacy.export');
    Route::get('/app/me/data/exports/{dataRequest}', [PrivacyController::class, 'download'])->name('members.privacy.download');
    Route::get('/app/me/data/correct', [PrivacyController::class, 'correct'])->name('members.privacy.correct');
    Route::post('/app/me/data/correct', [PrivacyController::class, 'storeCorrection'])->name('members.privacy.correct.store');
    // Delete my account (S3.21): a fresh code check first; the page is the no-JavaScript form of the sheet on Your data.
    Route::get('/app/me/data/delete', [PrivacyController::class, 'delete'])->name('members.privacy.delete');
    Route::post('/app/me/data/delete', [PrivacyController::class, 'destroy'])->middleware('offline.clear')->name('members.privacy.delete.store');
    Route::get('/app/me/confirm', [ConfirmController::class, 'show'])->name('members.confirm');
    Route::post('/app/me/confirm/send', [ConfirmController::class, 'send'])->name('members.confirm.send');
    Route::post('/app/me/confirm', [ConfirmController::class, 'check'])->name('members.confirm.check');

    // Joining (S3.01): find your union and branch (prototype "Find your union").
    Route::get('/app/join/union', [UnionController::class, 'show'])->name('members.join.union');
    Route::post('/app/join/union', [UnionController::class, 'choose'])->name('members.join.union.choose');
    Route::post('/app/join/branch', [UnionController::class, 'branch'])->name('members.join.branch');
    Route::post('/app/join/union/missing', [UnionController::class, 'missing'])
        ->middleware('throttle:public-form')->name('members.join.union_missing');

    // Joining (S3.10): prove membership (prototype "Prove membership") and choose messages ("Choose what we send you").
    Route::get('/app/join/prove', [ProveController::class, 'show'])->name('members.join.prove');
    Route::post('/app/join/prove', [ProveController::class, 'store'])->name('members.join.prove.store');
    Route::middleware('permissions-policy:camera=(self)')->group(function (): void {
        Route::get('/app/join/prove/payslip', [ProveController::class, 'showPayslip'])->name('members.join.payslip');
        Route::post('/app/join/prove/payslip', [ProveController::class, 'storePayslip'])->name('members.join.payslip.store');
    });
    Route::get('/app/join/consent', [ConsentController::class, 'show'])->name('members.join.consent');
    Route::post('/app/join/consent', [ConsentController::class, 'store'])->name('members.join.consent.store');

    // Joining (S3.11): where the person stands (prototype "Your union is checking", "Union could not confirm you", "You're in").
    Route::get('/app/join/pending', [ResultController::class, 'pending'])->name('members.join.pending');
    Route::get('/app/join/rejected', [ResultController::class, 'rejected'])->name('members.join.rejected');
    Route::get('/app/join/done', [ResultController::class, 'done'])->name('members.join.done');

    // Contact us (S3.11): the brand's contact details until the help centre (M9).
    Route::get('/app/contact', ContactController::class)->name('members.contact');
});
