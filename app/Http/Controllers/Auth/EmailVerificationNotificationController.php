<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EmailVerificationNotificationController extends Controller
{
    public function show(Request $request): InertiaResponse|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return to_route('home');
        }

        Inertia::encryptHistory();

        return Inertia::render('VerifyEmail', ['email' => $request->user()->email]);
    }

    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $request->inertia()
                ? to_route('home')
                : response()->json(['status' => 'already-verified']);
        }

        $request->user()->sendEmailVerificationNotification();

        if ($request->inertia()) {
            Inertia::flash('verificationStatus', 'link-sent');

            return to_route('verification.notice');
        }

        return response()->json(['status' => 'verification-link-sent']);
    }
}
