<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller {
    public function login(Request $request) {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::firstOrCreate(
            ['email' => env('ADMIN_USER')],
            ['name' => 'Admin', 'password' => Hash::make(env('ADMIN_PASSWORD'))]
        );

        if ($data['email'] !== $user->email || !Hash::check($data['password'], $user->password)) {
            return response()->json(['error' => 'invalid_credentials'], 401);
        }

        return response()->json(['token' => $user->createToken('admin-token')->plainTextToken]);
    }
}
