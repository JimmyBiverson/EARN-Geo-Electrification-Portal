<?php

namespace App;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PortalMail
{
    public static function settings(): ?object
    {
        return DB::table('portal_mail_settings')->where('id', 1)->first();
    }

    public static function apply(): void
    {
        if (! Schema::hasTable('portal_mail_settings') || ! ($settings = self::settings())) {
            return;
        }
        config([
            'mail.default' => 'portal-smtp',
            'mail.mailers.portal-smtp' => [
                'transport' => 'smtp',
                'scheme' => $settings->scheme,
                'host' => $settings->host,
                'port' => $settings->port,
                'username' => $settings->username,
                'password' => Crypt::decryptString($settings->encrypted_password),
                'require_tls' => true,
                'timeout' => 10,
            ],
            'mail.from' => ['address' => $settings->from_address, 'name' => $settings->from_name],
        ]);
    }
}
