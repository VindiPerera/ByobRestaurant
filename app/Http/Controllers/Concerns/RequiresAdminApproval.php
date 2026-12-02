<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Lets a non-admin carry out an admin-only action once an active admin enters
 * their email and password. Admins are approved without being asked.
 *
 * Failures are JSON with `requires_admin_approval: true`, so the page knows to
 * show (or keep showing) the admin approval popup.
 */
trait RequiresAdminApproval
{
    protected function approvingAdmin(Request $request, string $action): User
    {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isAdmin()) {
            return $user;
        }

        $email = trim((string) $request->input('admin_email'));
        $password = (string) $request->input('admin_password');

        if ($email === '' || $password === '') {
            $this->denyApproval("Admin approval is required to {$action}.", array_filter([
                'admin_email' => $email === '' ? 'Admin email is required.' : null,
                'admin_password' => $password === '' ? 'Admin password is required.' : null,
            ]));
        }

        // Stop a non-admin from guessing the admin password.
        $key = 'admin-approval:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->denyApproval(
                'Too many failed attempts. Try again in ' . RateLimiter::availableIn($key) . ' seconds.',
                ['admin_password' => 'Too many failed attempts.'],
                429
            );
        }

        $admin = User::where('email', $email)->where('status', 'active')->first();

        if (! $admin || ! $admin->isAdmin() || ! Hash::check($password, $admin->password)) {
            RateLimiter::hit($key, 60);
            $this->denyApproval('Invalid admin email or password.', ['admin_password' => 'Invalid admin email or password.']);
        }

        RateLimiter::clear($key);

        return $admin;
    }

    private function denyApproval(string $message, array $errors, int $status = 422): never
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'requires_admin_approval' => true,
            'message' => $message,
            'errors' => array_map(fn ($error) => [$error], $errors),
        ], $status));
    }
}
