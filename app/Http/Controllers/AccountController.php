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
