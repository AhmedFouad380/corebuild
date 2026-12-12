<?php

namespace App\Http\Controllers;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The client login form on the home page. It signs in only users who may open the client
 * portal (see User::canAccessPanel) and sends them there; staff use the panel's own login.
 */
class ClientLoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function __invoke(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->only('email', 'password'), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'اكتب الإيميل.',
            'email.email' => 'الإيميل مش مكتوب صح.',
            'password.required' => 'اكتب كلمة السر.',
        ]);

        if ($validator->fails()) {
            return $this->failed($request, $validator->errors()->first());
        }

        $credentials = $validator->validated();

        $key = 'client-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return $this->failed($request, "محاولات كتير. جرّب تاني بعد {$minutes} دقيقة.");
        }

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key);

            return $this->failed($request, 'الإيميل أو كلمة السر مش صح.');
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $portal = Filament::getPanel('client');

        if (! $user->canAccessPanel($portal)) {
            Auth::guard('web')->logout();
            RateLimiter::hit($key);

            return $this->failed($request, 'الحساب ده مش حساب عميل. لو انت من فريق العمل ادخل من "دخول الفريق".');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->to($portal->getUrl());
    }

    private function failed(Request $request, string $message): RedirectResponse
    {
        return redirect()->to(route('home').'#login')
            ->withErrors(['email' => $message], 'clientLogin')
            ->withInput($request->only('email', 'remember'));
    }
}
