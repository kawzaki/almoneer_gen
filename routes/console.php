<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('admin:reset-2fa {login : User email or username}', function (string $login) {
    $user = User::where('email', $login)->orWhere('username', $login)->first();

    if (!$user) {
        $this->error("User not found: {$login}");
        return 1;
    }

    $user->disableTwoFactor();
    $this->info("Two-factor authentication has been disabled for {$user->name} ({$user->email}).");
    return 0;
})->purpose('Emergency reset of two-factor authentication for an admin user');
