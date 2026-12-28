<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\NorthCatalogue;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

final class AccountController extends Controller
{
    public function registration(): View
    {
        return view('survey.registration', ['districts' => NorthCatalogue::names()]);
    }

    public function register(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique(User::class)],
            'district' => ['required', Rule::in(NorthCatalogue::names())],
            'password' => self::passwordRules(),
        ]);
        $user = $this->save(new User, $data + ['role' => 'community']);
        Auth::login($user);
        $request->session()->regenerate();

        return $this->sendVerification($request);
    }

    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail() ? redirect()->route('workspace') : view('survey.verify');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->intended(route('workspace'))->with('notice', 'Email verified.');
    }

    public function sendVerification(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('workspace');
        }
        try {
            $this->requireDelivery();
            $request->user()->sendEmailVerificationNotification();
        } catch (Throwable $error) {
            Log::warning('Account verification mail failed', ['exception' => $error::class]);

            return redirect()->route('verification.notice')->withErrors(['email' => 'Email delivery is unavailable. Try again or contact the portal administrator.']);
        }

        return redirect()->route('verification.notice')->with('notice', 'Verification link sent. Check your inbox and spam folder.');
    }

    public function index(Request $request, ?User $account = null): View
    {
        $this->authorizeAdmin($request);
        $search = $request->validate(['search' => ['nullable', 'string', 'max:120']])['search'] ?? null;
        $accounts = User::query()
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->where('email', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))
            ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();
        $districts = NorthCatalogue::names();
        $roles = config('survey.workspaces');

        return view('survey.accounts', compact('account', 'accounts', 'districts', 'roles', 'search'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $user = $this->save(new User, $this->accountData($request) + ['password' => Str::random(40)]);

        return $this->invite($request, $user);
    }

    public function update(Request $request, User $account): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $this->accountData($request, $account);
        abort_if($account->is($request->user()) && $data['role'] !== $account->role, 422, 'Your own administrator role cannot be changed here.');
        $changedEmail = $data['email'] !== $account->email;
        if ($changedEmail) {
            $self = $account->is($request->user());
            DB::transaction(function () use ($account, $data, $self): void {
                DB::table(config('auth.passwords.users.table'))->where('email', $account->email)->delete();
                $this->save($account, $data + ['email_verified_at' => null, 'remember_token' => Str::random(60)]
                    + ($self ? [] : ['password' => Str::random(40)]));
            });
            if ($self) {
                Auth::setUser($account);

                return $this->sendVerification($request);
            }

            return $this->invite($request, $account);
        }
        $this->save($account, $data);

        return redirect()->route('accounts.index', $account)->with('notice', 'Account updated.');
    }

    public function invite(Request $request, User $account): RedirectResponse
    {
        $this->authorizeAdmin($request);
        try {
            $this->requireDelivery();
            $status = Password::sendResetLink(['email' => $account->email]);
            $notice = $status === Password::ResetLinkSent ? 'Password setup link sent.' : 'Account saved. Wait before sending another setup link.';
        } catch (Throwable $error) {
            Log::warning('Account setup mail failed', ['exception' => $error::class]);
            $notice = 'Account saved. Email delivery failed. Retry from Users after mail is available.';
        }

        return redirect()->route('accounts.index', $account)->with('notice', $notice);
    }

    public function passwordForm(Request $request, string $token): View
    {
        return view('survey.account-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function setPassword(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254'],
            'password' => self::passwordRules(),
        ]);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PasswordReset) {
            return back()->withErrors(['email' => 'This setup link is invalid or expired. Ask the administrator for a new link.']);
        }

        return redirect()->route('login')->with('notice', 'Password saved. Sign in to continue.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'central-admin', 403);
    }

    private function requireDelivery(): void
    {
        if (app()->environment('production') && in_array(Mail::getDefaultDriver(), ['log', 'array'], true)) {
            throw new \RuntimeException('Configure a delivering mail transport.');
        }
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }

    private function accountData(Request $request, ?User $account = null): array
    {
        $this->normalizeEmail($request);

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254', Rule::unique(User::class)->ignore($account)],
            'role' => ['required', Rule::in(array_keys(config('survey.workspaces')))],
            'district' => ['required_if:role,community,district', 'nullable', Rule::in(NorthCatalogue::names())],
        ]) + ['district' => null];
    }

    private static function passwordRules(): array
    {
        return ['required', 'string', 'min:12', 'confirmed', function (string $attribute, string $value, \Closure $fail): void {
            if (strlen($value) > 72) {
                $fail('Use a password no longer than 72 bytes.');
            }
        }];
    }

    private function save(User $user, array $data): User
    {
        try {
            $user->forceFill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email already has an account.']);
        }

        return $user;
    }
}
