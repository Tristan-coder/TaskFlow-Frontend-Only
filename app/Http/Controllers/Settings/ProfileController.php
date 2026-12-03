<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Queries\AccountRetention;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request, AccountRetention $retention): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => true,
            'deletionBlocked' => ! $user->hasVerifiedEmail() || $retention->blocksDeletion($user),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, AccountRetention $retention): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);
        $deleted = DB::transaction(function () use ($user, $retention): bool {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($retention->blocksDeletion($account)) {
                return false;
            }

            return (bool) $account->delete();
        });
        if (! $deleted) {
            return back()->withErrors(['password' => 'This account has workspace records and cannot be deleted here. Contact your workspace administrator to review your options.']);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
