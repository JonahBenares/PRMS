<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use App\Models\Employees;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    /**
     * First two words of the employee's name (e.g. "Juan Dela" from "Juan Dela Cruz").
     */
    private function firstName($employee): string
    {
        $parts = preg_split('/\s+/', trim((string) $employee->employee_name), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_slice($parts, 0, 2));
    }

    public function login_form()
    {
        return response()->json([
            'username' => null,
            'password' => null,
        ]);
    }

    // LOGIN
    public function login_process(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        try {
            // Select only what login needs (make sure `username` is indexed)
            $employee = Employees::select('id', 'employee_name', 'username', 'password', 'role')
                ->where('username', $request->username)
                ->first();
        } catch (QueryException $e) {
            Log::error('Login DB error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Unable to connect to the server. Please contact IT for assistance.',
            ], 503);
        }

        if (!$employee || !Hash::check($request->password, $employee->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid username or password.',
            ], 401);
        }

        // Upgrade old hashes to the current (faster) bcrypt cost on login
        if (Hash::needsRehash($employee->password)) {
            $employee->forceFill([
                'password' => Hash::make($request->password),
            ])->saveQuietly();
        }

        // Remove old tokens so personal_access_tokens doesn't keep growing
        // (this keeps one active session per employee)
        foreach ($employee->tokens as $oldToken) {
            Cache::forget('token_activity_' . $oldToken->getKey());
        }
        $employee->tokens()->delete();

        $token = $employee->createToken('MyApp')->plainTextToken;

        return response()->json([
            'success' => true,
            'data' => [
                'token'      => $token,
                'first_name' => $this->firstName($employee),
                'username'   => $employee->username,
                'role'       => $employee->role,
            ],
            'message' => 'Employee login successfully.',
        ], 200);
    }

    // DASHBOARD (session check used by the navigation layout)
    public function dashboard(Request $request)
    {
        $employee = $request->user();

        return response()->json([
            'first_name' => $this->firstName($employee),
            'role'       => $employee->role,
        ]);
    }

    // REAL-TIME CHECK: is the typed current password correct? (no changes made)
    public function check_current_password(Request $request)
    {
        return response()->json([
            'valid' => Hash::check((string) $request->current_password, $request->user()->password),
        ]);
    }

    // CHANGE PASSWORD (modal). Form rules live in the Vue component.
    // The current-password check stays here because it is authentication, not form validation.
    public function update_password(Request $request)
    {
        $employee = $request->user();

        if (!Hash::check((string) $request->current_password, $employee->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $employee->update([
            'password' => Hash::make((string) $request->new_password),
        ]);

        // Sign out everywhere, including this session
        foreach ($employee->tokens as $token) {
            Cache::forget('token_activity_' . $token->getKey());
        }
        $employee->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    // LOGOUT
    public function logout(Request $request)
    {
        $employee = $request->user();

        if ($employee && $employee->currentAccessToken()) {
            $token = $employee->currentAccessToken();

            Cache::forget('token_activity_' . $token->getKey());

            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }
}