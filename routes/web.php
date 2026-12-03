<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MemberOptionsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::pattern('workspace', '[0-9]{1,18}');
Route::pattern('project', '[0-9]{1,18}');
Route::pattern('task', '[0-9]{1,18}');
Route::pattern('member', '[0-9]{1,18}');
Route::pattern('comment', '[0-9]{1,18}');
Route::pattern('invite', '[0-9]{1,18}');

Route::inertia('/', 'welcome')->name('home');
Route::get('invite/{token}', [InvitationController::class, 'capture'])->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('invite.capture');
Route::get('invite', [InvitationController::class, 'show'])->name('invite.show');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', [WorkspaceController::class, 'index'])->name('dashboard');
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspace.index');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspace.store');
    Route::post('invite/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invite.accept');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'read']);
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
    Route::prefix('w/{workspace}')->group(function (): void {
        Route::get('/', [DashboardController::class, 'show'])->name('workspace.show');
        Route::get('my-tasks', [DashboardController::class, 'show'])->name('workspace.my');
        Route::get('settings', [WorkspaceController::class, 'settings'])->name('workspace.settings');
        Route::patch('/', [WorkspaceController::class, 'update']);
        Route::post('archive', [WorkspaceController::class, 'archive'])->name('workspace.archive');
        Route::post('restore', [WorkspaceController::class, 'archive'])->name('workspace.restore');
        Route::post('ownership-transfer', [WorkspaceController::class, 'transfer'])->middleware('throttle:6,1');
        Route::get('members', [WorkspaceController::class, 'memberIndex']);
        Route::get('member-options', MemberOptionsController::class)->middleware('throttle:60,1')->name('workspace.member-options');
        Route::match(['patch', 'delete'], 'members/{member}', [WorkspaceController::class, 'memberChange']);
        Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:10,1');
        Route::post('invitations/{invite}/revoke', [InvitationController::class, 'revoke']);
        Route::get('projects', [DashboardController::class, 'show'])->name('project.index');
        Route::post('projects', [ProjectController::class, 'store']);
        Route::prefix('projects/{project}')->group(function (): void {
            Route::get('/', [ProjectController::class, 'show'])->name('project.show');
            Route::get('board', [ProjectController::class, 'show'])->name('project.board');
            Route::patch('/', [ProjectController::class, 'update']);
            Route::post('archive', [ProjectController::class, 'archive'])->name('project.archive');
            Route::post('restore', [ProjectController::class, 'archive'])->name('project.restore');
            Route::match(['post', 'delete'], 'members', [ProjectController::class, 'member']);
            Route::post('tasks', [TaskController::class, 'store']);
            Route::prefix('tasks/{task}')->group(function (): void {
                Route::get('/', [TaskController::class, 'show'])->name('task.show');
                Route::patch('/', [TaskController::class, 'update']);
                Route::patch('move', [TaskController::class, 'move']);
                Route::patch('assignee', [TaskController::class, 'assign']);
                Route::post('archive', [TaskController::class, 'archive'])->name('task.archive');
                Route::post('restore', [TaskController::class, 'archive'])->name('task.restore');
                Route::post('comments', [TaskController::class, 'comment']);
                Route::match(['patch', 'delete'], 'comments/{comment}', [TaskController::class, 'comment']);
            });
        });
    });
});
require __DIR__.'/settings.php';
