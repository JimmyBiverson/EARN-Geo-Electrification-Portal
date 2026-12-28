<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function create(Request $request): RedirectResponse|View
    {
        return $request->user() ? redirect()->route('workspace') : view('survey.login');
    }

    public function store(Request $request, AccountController $accounts): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:1024']]);
        $credentials['email'] = Str::lower($credentials['email']);

        if (! Auth::attempt($credentials+['suspended_at'=>null])) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $intendedPath = parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH);
        if (! $request->user()->hasVerifiedEmail() && ! str_starts_with((string) $intendedPath, '/email/verify/')) {
            return $accounts->sendVerification($request);
        }

        return redirect()->intended(route('workspace'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
