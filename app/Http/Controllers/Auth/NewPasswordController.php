<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Controller responsible for handling new password requests.
 */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token): InertiaResponse
    {
        $email = $request->query('email');

        Inertia::encryptHistory();

        return Inertia::render('ResetPassword', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ]);
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If successful we
        // will update the password on the actual user model and push it to the
        // database. Otherwise parse the error and return the response.
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use ($request) {
                $user->forceFill([
                    'password' => Hash::make($request->string('password')),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status != Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [
                    $request->inertia()
                    ? 'This reset link is invalid or has expired. Request a new link.'
                    : __($status),
                ],
            ]);
        }

        if ($request->inertia()) {
            Inertia::clearHistory();
            Inertia::flash('passwordStatus', 'password-reset');

            return to_route('login.create');
        }

        return response()->json(['status' => __($status)]);
    }
}
