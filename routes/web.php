<?php

declare(strict_types=1);

use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\FinancialDocumentController;
use App\Http\Controllers\FirebaseMessagingServiceWorkerController;
use App\Http\Controllers\TicketAttachmentController;
use App\Http\Controllers\Web\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Web\Auth\InviteRegistrationController;
use App\Http\Controllers\Web\Auth\NewPasswordController;
use App\Http\Controllers\Web\Auth\PasswordResetLinkController;
use App\Http\Controllers\Web\JoinBuildingController;
use App\Http\Controllers\Web\NotificationLaunchController;
use App\Http\Controllers\Web\PageController;
use App\Http\Controllers\Web\Portal\AnnouncementController;
use App\Http\Controllers\Web\Portal\BuildingContextController;
use App\Http\Controllers\Web\Portal\DashboardController;
use App\Http\Controllers\Web\Portal\NeighborBoardController;
use App\Http\Controllers\Web\Portal\NotificationController;
use App\Http\Controllers\Web\Portal\PollVoteController;
use App\Http\Controllers\Web\Portal\ProfileController;
use App\Http\Controllers\Web\Portal\TicketController;
use App\Http\Controllers\Web\SetSiteLocaleController;
use App\Http\Middleware\EnsurePortalBuildingContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('portal.dashboard')
        : redirect()->route('login');
});

Route::post('locale', SetSiteLocaleController::class)->name('locale.update');

Route::get('digital-presentation', [PageController::class, 'professionals'])->name('pages.professionals');
Route::redirect('za-upravnike', '/digital-presentation', 301);

Route::get('page/{slug}', [PageController::class, 'show'])->name('pages.show');

// Public, unauthenticated route - Firebase Messaging requires the SW to live at site root.
Route::get('firebase-messaging-sw.js', FirebaseMessagingServiceWorkerController::class)
    ->name('firebase-messaging-sw');

Route::get('notifications/open', NotificationLaunchController::class)
    ->name('notification.launch');

Route::middleware('guest')->group(function (): void {
    Route::get('join/{token}', [JoinBuildingController::class, 'show'])->name('join.show');
    Route::post('join/{token}', [JoinBuildingController::class, 'store'])->middleware('throttle:join-onboarding')->name('join.store');
    Route::get('invite/{token}', [InviteRegistrationController::class, 'show'])->name('invite.show');
    Route::post('invite/{token}', [InviteRegistrationController::class, 'store'])->middleware('throttle:10,1')->name('invite.store');
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('finances/documents/{document}', [FinancialDocumentController::class, 'download'])
        ->name('finances.documents.download');

    Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
    Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');

    Route::prefix('portal')->name('portal.')->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
        Route::post('buildings/{building}/switch', BuildingContextController::class)->name('buildings.switch');

        Route::middleware(EnsurePortalBuildingContext::class)->group(function (): void {
            Route::get('neighbor-board', [NeighborBoardController::class, 'index'])->name('neighbor-board.index');
            Route::get('neighbor-board/create', [NeighborBoardController::class, 'create'])->name('neighbor-board.create');
            Route::post('neighbor-board', [NeighborBoardController::class, 'store'])->name('neighbor-board.store');
            Route::get('neighbor-board/{post}', [NeighborBoardController::class, 'show'])->name('neighbor-board.show');
            Route::get('neighbor-board/{post}/edit', [NeighborBoardController::class, 'edit'])->name('neighbor-board.edit');
            Route::put('neighbor-board/{post}', [NeighborBoardController::class, 'update'])->name('neighbor-board.update');
            Route::delete('neighbor-board/{post}', [NeighborBoardController::class, 'destroy'])->name('neighbor-board.destroy');
            Route::post('neighbor-board/{post}/resolve', [NeighborBoardController::class, 'markResolved'])->name('neighbor-board.resolve');
            Route::post('neighbor-board/{post}/comments', [NeighborBoardController::class, 'comment'])->name('neighbor-board.comments.store');
            Route::post('neighbor-board/{post}/archive', [NeighborBoardController::class, 'archive'])->name('neighbor-board.archive');
            Route::post('neighbor-board/{post}/restore', [NeighborBoardController::class, 'restore'])->name('neighbor-board.restore');
            Route::post('neighbor-board/{post}/pin', [NeighborBoardController::class, 'togglePin'])->name('neighbor-board.pin');
            Route::post('neighbor-board/{post}/lock-comments', [NeighborBoardController::class, 'toggleCommentsLock'])->name('neighbor-board.lock-comments');

            Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
            Route::get('tickets/create', [TicketController::class, 'create'])->name('tickets.create');
            Route::post('tickets', [TicketController::class, 'store'])->name('tickets.store');
            Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
            Route::get('tickets/{ticket}/attachments/{attachment}', [TicketAttachmentController::class, 'download'])->name('tickets.attachments.download');
            Route::get('tickets/{ticket}/edit', [TicketController::class, 'edit'])->name('tickets.edit');
            Route::put('tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
            Route::post('tickets/{ticket}/comments', [TicketController::class, 'comment'])->name('tickets.comments.store');
            Route::post('tickets/{ticket}/affected', [TicketController::class, 'toggleAffected'])->name('tickets.affected.toggle');

            Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
            Route::get('announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
            Route::post('announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
            Route::get('announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
            Route::get('announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
            Route::put('announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
            Route::post('announcements/{announcement}/approve', [AnnouncementController::class, 'approve'])->name('announcements.approve');
            Route::get('announcements/{announcement}/attachments/{attachment}', [AnnouncementController::class, 'downloadAttachment'])->name('announcements.attachments.download');

            Route::post('polls/{poll}/vote', PollVoteController::class)->name('polls.vote');
        });
    });
});
