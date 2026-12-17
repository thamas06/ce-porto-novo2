<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ChurchLifeController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('files/{path}', [AdminController::class, 'file'])->where('path', '.*')->middleware('signed:relative')->name('files');

Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('code', [AuthController::class, 'sendCode']);
    Route::post('verify', [AuthController::class, 'verify']);
});

// Ouvert aux invités : accueil, verset, programmes, annonces publiques
Route::middleware(['token:optional', 'throttle:api'])->group(function () {
    Route::get('church', [ChurchLifeController::class, 'info']);
    Route::get('home', [ChurchLifeController::class, 'home']);
    Route::get('verses', [ChurchLifeController::class, 'verses']);
    Route::get('verses/{verse}', [ChurchLifeController::class, 'showVerse']);
    Route::get('programs', [ChurchLifeController::class, 'programs']);
    Route::get('programs/{program}', [ChurchLifeController::class, 'showProgram']);
    Route::get('announcements', [ChurchLifeController::class, 'announcements']);
    Route::get('announcements/{id}', [ChurchLifeController::class, 'showAnnouncement'])->whereNumber('id');
});

Route::middleware(['token', 'throttle:api'])->group(function () {
    // Compte, y compris en attente de validation
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/sessions', [AuthController::class, 'sessions']);
    Route::delete('auth/sessions/{id}', [AuthController::class, 'revoke']);
    Route::get('me', [ProfileController::class, 'show']);
    Route::put('me', [ProfileController::class, 'update']);
    Route::post('me/photo', [ProfileController::class, 'photo']);
    Route::put('me/password', [ProfileController::class, 'password'])->middleware('throttle:sensitive');
    Route::put('me/preferences', [ProfileController::class, 'preferences']);
    Route::post('me/push-token', [ProfileController::class, 'pushToken']);
    Route::post('me/deletion', [ProfileController::class, 'requestDeletion']);
    Route::get('notifications', [AdminController::class, 'notifications']);
    Route::post('notifications/read', [AdminController::class, 'readNotifications']);

    // Membres validés
    Route::middleware('role:active')->group(function () {
        Route::get('members', [MemberController::class, 'index']);
        Route::get('members/options', [MemberController::class, 'options']);
        Route::get('members/birthdays', [MemberController::class, 'birthdays']);
        Route::get('members/{id}', [MemberController::class, 'show'])->whereNumber('id');
        Route::get('resources', [LibraryController::class, 'resources']);
        Route::get('resources/{resource}', [LibraryController::class, 'showResource']);
        Route::get('songs', [LibraryController::class, 'songs']);
        Route::get('songs/{song}', [LibraryController::class, 'showSong']);
        Route::post('plays/{type}/{id}', [LibraryController::class, 'play'])->whereIn('type', ['resource', 'song']);
        Route::post('favorites/{type}/{id}', [LibraryController::class, 'favorite'])->whereIn('type', ['resource', 'song', 'verse']);
        Route::get('playlists', [LibraryController::class, 'playlists']);
        Route::post('playlists', [LibraryController::class, 'savePlaylist']);
        Route::put('playlists/{id}', [LibraryController::class, 'savePlaylist']);
        Route::delete('playlists/{id}', [LibraryController::class, 'deletePlaylist']);
        Route::post('verses/{verse}/react', [ChurchLifeController::class, 'react']);

        Route::get('groups', [ChatController::class, 'groups']);
        Route::post('groups/{group}/join', [ChatController::class, 'join']);
        Route::post('groups/{group}/leave', [ChatController::class, 'leave']);
        Route::put('groups/{group}/preferences', [ChatController::class, 'preferences']);
        Route::get('groups/{group}/messages', [ChatController::class, 'messages']);
        Route::post('groups/{group}/messages', [ChatController::class, 'send'])->middleware('throttle:messages');
        Route::get('groups/{group}/participants', [ChatController::class, 'participants']);
        Route::post('groups/{group}/participants/{user}', [ChatController::class, 'act']);
        Route::put('groups/{group}', [ChatController::class, 'updateGroup']);
        Route::delete('messages/{message}', [ChatController::class, 'remove']);
        Route::post('messages/{message}/pin', [ChatController::class, 'pin']);
        Route::post('messages/{message}/report', [ChatController::class, 'report']);
        Route::get('reports', [ChatController::class, 'reports']);
        Route::post('reports/{report}/dismiss', [ChatController::class, 'closeReport']);
    });

    // Leaders : annonces et programmes de leur département. POST pour accepter les fichiers.
    Route::middleware('role:leader')->group(function () {
        Route::get('my-departments', [ChurchLifeController::class, 'myDepartments']);
        Route::post('programs', [ChurchLifeController::class, 'saveProgram']);
        Route::post('programs/{program}', [ChurchLifeController::class, 'saveProgram']);
        Route::delete('programs/{program}', [ChurchLifeController::class, 'deleteProgram']);
        Route::post('announcements', [ChurchLifeController::class, 'saveAnnouncement']);
        Route::post('announcements/{announcement}', [ChurchLifeController::class, 'saveAnnouncement']);
        Route::delete('announcements/{announcement}', [ChurchLifeController::class, 'deleteAnnouncement']);
        Route::get('departments', [MemberController::class, 'departments']);
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('members', [MemberController::class, 'store']);
        Route::put('members/{member}', [MemberController::class, 'update']);
        Route::post('members/{member}/photo', [MemberController::class, 'photo']);
        Route::delete('members/{member}', [MemberController::class, 'destroy']);
        Route::get('members/export/{format}', [MemberController::class, 'export'])->whereIn('format', ['pdf', 'xlsx']);
        Route::post('departments', [MemberController::class, 'saveDepartment']);
        Route::put('departments/{department}', [MemberController::class, 'saveDepartment']);
        Route::delete('departments/{department}', [MemberController::class, 'deleteDepartment']);
        Route::post('resources', [LibraryController::class, 'saveResource']);
        Route::post('resources/{resource}', [LibraryController::class, 'saveResource']);
        Route::delete('resources/{resource}', [LibraryController::class, 'deleteResource']);
        Route::post('songs', [LibraryController::class, 'saveSong']);
        Route::post('songs/{song}', [LibraryController::class, 'saveSong']);
        Route::delete('songs/{song}', [LibraryController::class, 'deleteSong']);
        Route::post('verses', [ChurchLifeController::class, 'saveVerse']);
        Route::post('verses/{verse}', [ChurchLifeController::class, 'saveVerse']);
        Route::delete('verses/{verse}', [ChurchLifeController::class, 'deleteVerse']);

        Route::get('admin/dashboard', [AdminController::class, 'dashboard']);
        Route::get('admin/users', [AdminController::class, 'users']);
        Route::post('admin/users/{user}/approve', [AdminController::class, 'approve']);
        Route::post('admin/users/{user}/reject', [AdminController::class, 'reject']);
        Route::post('admin/users/{user}/disconnect', [AdminController::class, 'disconnect']);
        Route::put('admin/users/{user}', [AdminController::class, 'updateUser']);
        Route::post('admin/notifications', [AdminController::class, 'broadcast'])->middleware('throttle:sensitive');
        Route::get('admin/audit', [AdminController::class, 'audit']);
    });

    Route::middleware('role:super')->group(function () {
        Route::delete('admin/users/{user}', [AdminController::class, 'deleteUser']);
        Route::get('admin/settings', [AdminController::class, 'settings']);
        Route::post('admin/settings', [AdminController::class, 'saveSettings']);
    });
});
