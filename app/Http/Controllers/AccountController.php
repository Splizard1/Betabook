<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\UpdateAccountRequest;
use App\Services\DeleteAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Controller responsible for managing user account settings.
 */
class AccountController extends Controller
{
    public function edit(Request $request): InertiaResponse
    {
        Inertia::encryptHistory();

        return Inertia::render('AccountSettings', [
            'account' => $request->user()->only(['name', 'email']),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->loadCount(['followers', 'following', 'followedGyms'])
        );
    }

    public function update(UpdateAccountRequest $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->safe()->only(['name', 'email']));
        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        if ($request->routeIs('account.update')) {
            Inertia::flash('accountStatus', $emailChanged ? 'email-changed' : 'details-saved');

            return to_route('account.settings');
        }

        return $this->show($request);
    }

    // Update the user's preference for appearing on gym leaderboards 
    public function updateGymLeaderboardPreference(Request $request): RedirectResponse
    {
        $request->validate(['show_on_gym_leaderboards' => ['required', 'boolean']]);
        $show = $request->boolean('show_on_gym_leaderboards');
        $user = $request->user();

        // Verification is required to join. Members can always withdraw their consent.
        if ($show && !$user->hasVerifiedEmail()) {
            return back()->withErrors(['show_on_gym_leaderboards' => 'Verify your email to join gym leaderboards.']);
        }

        $user->show_on_gym_leaderboards = $show;
        $user->save();

        return to_route('climb-log');
    }

    public function destroy(DeleteAccountRequest $request, DeleteAccount $deleteAccount): Response
    {
        $deleteAccount->handle($request->user());

        if ($request->hasSession()) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('sanctum')->forgetUser();

        return response()->noContent();
    }
}
