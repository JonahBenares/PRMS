<?php

namespace App\Http\Controllers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cache;
use App\Models\User;

use Illuminate\Http\Request;

class AuthController extends Controller
{
    private const SESSION_TIMEOUT = 30;

    public function login_form()
    {
        return response()->json([
            'email' => null,
            'password' => null,
        ]);
    }

    // LOGIN

    public function login_process(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $credentials = $request->only('email', 'password');

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        // Regenerate session ID after successful login
        $request->session()->regenerate();

        $user = Auth::user();

        return response()->json([
            'success' => true,
            'data' => [
                'name' => $user->name,
            ],
            'message' => 'User login successfully',
        ], 200);
    }

    // DASHBOARD
    public function dashboard(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'name' => $user->name,
            'temp_password' => $user->temp_password,
        ]);
    }

    // CHANGE PASSWORD FORM
    public function change_password(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
        ]);
    }

    // CREATE CREDENTIAL FORM
    public function create_credential(Request $request)
    {
        return response()->json([
            'new_password' => '',
            'confirm_password' => '',
        ]);
    }

    // EDIT PASSWORD
    public function edit_password(Request $request)
    {
        $user = $request->user();

        if (!$user || $user->change_password != 0) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized password change.',
            ], 403);
        }

        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $user->update([
            'password' => Hash::make($request->password),
            'temp_password' => null,
            'change_password' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Password updated successfully.',
        ]);
    }

    // LOGOUT
    public function logout(Request $request)
    {
        $user = $request->user();

        if ($user && $user->currentAccessToken()) {
            $token = $user->currentAccessToken();

            Cache::forget('token_activity_' . $token->getKey());

            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }
}
