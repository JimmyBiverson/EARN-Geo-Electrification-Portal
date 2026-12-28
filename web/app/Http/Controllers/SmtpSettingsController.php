<?php

namespace App\Http\Controllers;

use App\PortalMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

final class SmtpSettingsController extends Controller
{
    public function show(Request $request): View
    {
        $this->authorizeAdmin($request);
        $settings = PortalMail::settings();
        $passwordStored = (bool) $settings?->encrypted_password;
        unset($settings->encrypted_password);

        return view('survey.smtp', compact('settings', 'passwordStored'));
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $settings = PortalMail::settings();
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/\A[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?\z/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'scheme' => ['required', 'in:smtp,smtps'],
            'username' => ['required', 'string', 'max:254'],
            'smtp_password' => [$settings ? 'nullable' : 'required', 'string', 'max:512'],
            'from_address' => ['required', 'email', 'max:254'],
            'from_name' => ['required', 'string', 'max:120'],
        ]);
        $data['encrypted_password'] = $request->filled('smtp_password')
            ? Crypt::encryptString($data['smtp_password']) : $settings->encrypted_password;
        unset($data['smtp_password']);
        DB::table('portal_mail_settings')->updateOrInsert(['id' => 1], $data);

        return redirect()->route('settings.smtp')->with('notice', 'SMTP settings saved. Send a test email to check delivery.');
    }

    public function test(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        if (! PortalMail::settings()) {
            return back()->withErrors(['mail' => 'Save SMTP settings before sending a test.']);
        }
        try {
            PortalMail::apply();
            Mail::purge('portal-smtp');
            Mail::mailer('portal-smtp')->raw('SMTP is connected to EARN Electrification Portal.', function ($message) use ($request): void {
                $message->to($request->user()->email)->subject('EARN portal SMTP test');
            });
        } catch (Throwable $error) {
            Log::warning('Portal SMTP test failed', ['exception' => $error::class]);

            return back()->withErrors(['mail' => 'SMTP delivery failed. Check the host, port, TLS mode, sender and app password.']);
        }

        return back()->with('notice', 'The SMTP server accepted the test email. Check your inbox.');
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->role === 'central-admin', 403);
    }
}
