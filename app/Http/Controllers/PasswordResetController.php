<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Standard Laravel password broker reset — used for admin-issued account activation links. */
class PasswordResetController extends Controller
{
    public function show(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $status = Password::broker()->reset($data, function ($user, $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
                'email_verified_at' => $user->email_verified_at ?: now(),
            ])->save();
        });
        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'تم تعيين كلمة المرور وتفعيل البريد. يمكنك تسجيل الدخول الآن.');
        }
        throw ValidationException::withMessages(['email' => 'رابط التفعيل أو إعادة التعيين غير صالح أو منتهي. اطلب رابطاً جديداً من إدارة الشركة.']);
    }
}
