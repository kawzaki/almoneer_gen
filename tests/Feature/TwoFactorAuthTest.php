<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TotpService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('users');
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable()->unique();
            $table->string('role')->default('admin');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_used_slice')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::dropIfExists('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->string('type')->default('string');
            $table->timestamps();
        });
    }

    public function test_totp_service_matches_rfc6238_test_vector_and_supports_replay_protection(): void
    {
        $totp = new TotpService();

        // RFC 6238 SHA1 test vector: secret = "12345678901234567890" (Base32: GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ)
        // At T = 59s -> slice = floor(59/30) = 1 -> expected 6-digit code = 287082
        $rfcSecret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', $totp->getCode($rfcSecret, 1));

        // Live secret round-trip + Arabic digits + replay protection
        $secret = $totp->generateSecret(32);
        $currentCode = $totp->getCode($secret);

        $slice = $totp->verifyCode($secret, $currentCode);
        $this->assertNotNull($slice);

        // Replay of the exact same slice must be rejected
        $this->assertNull($totp->verifyCode($secret, $currentCode, 1, $slice));

        // Arabic digits must be accepted
        $arabicDigits = str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            $currentCode
        );
        $this->assertSame($slice, $totp->verifyCode($secret, $arabicDigits));
    }

    public function test_recovery_codes_are_single_use(): void
    {
        $totp = new TotpService();
        $plain = $totp->generateRecoveryCodes(8);
        $this->assertCount(8, $plain);

        $hashed = $totp->hashRecoveryCodes($plain);
        $remaining = $totp->consumeRecoveryCode($hashed, strtolower(str_replace('-', ' ', $plain[0])));

        $this->assertNotNull($remaining);
        $this->assertCount(7, $remaining);

        // Reusing the same code fails
        $this->assertNull($totp->consumeRecoveryCode($remaining, $plain[0]));
    }

    public function test_admin_can_enroll_challenge_use_recovery_and_disable_2fa(): void
    {
        $totp = new TotpService();

        $admin = User::create([
            'name'     => 'Test Super Admin',
            'username' => 'superadmin',
            'email'    => 'super@almoneer.org',
            'role'     => 'super_admin',
            'password' => Hash::make('StrongPass123!'),
        ]);

        // 1. Login without 2FA goes straight to dashboard
        $this->post('/login', [
            'login'    => 'super@almoneer.org',
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        // 2. Start 2FA enrollment
        $this->post(route('admin.security.2fa.start'))
            ->assertRedirect(route('admin.security.index'));

        $pendingSecret = session('admin_2fa_pending_secret');
        $this->assertNotEmpty($pendingSecret);

        // Confirm with invalid code -> fails
        $this->post(route('admin.security.2fa.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());

        // Confirm with valid code -> activates & flashes 8 recovery codes
        $validCode = $totp->getCode($pendingSecret);
        $response = $this->post(route('admin.security.2fa.confirm'), ['code' => $validCode]);
        $response->assertRedirect(route('admin.security.index'));
        $recoveryCodes = session('fresh_recovery_codes');
        $this->assertCount(8, $recoveryCodes);
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        // 3. Logout and login again -> must redirect to 2FA challenge without authenticating
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', [
            'login'    => 'superadmin',
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('login.two-factor'));

        // Still guest until 2FA passes!
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/login');

        // Replaying the same setup TOTP code must fail
        $this->post(route('login.two-factor.verify'), [
            'mode' => 'totp',
            'code' => $validCode,
        ])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Login using a single-use recovery code succeeds
        $this->post(route('login.two-factor.verify'), [
            'mode'          => 'recovery',
            'recovery_code' => $recoveryCodes[0],
            'trust_device'  => '1',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
        $this->assertCount(7, $admin->fresh()->two_factor_recovery_codes);

        // 4. Disable 2FA requires valid password
        $this->delete(route('admin.security.2fa.disable'), ['password' => 'WrongPass'])
            ->assertSessionHasErrors('disable_password');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        $this->delete(route('admin.security.2fa.disable'), ['password' => 'StrongPass123!'])
            ->assertRedirect(route('admin.security.index'));
        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_super_admin_can_reset_another_users_2fa(): void
    {
        $super = User::create([
            'name'     => 'Super',
            'username' => 'super1',
            'email'    => 'super1@almoneer.org',
            'role'     => 'super_admin',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $editor = User::create([
            'name'     => 'Editor',
            'username' => 'editor1',
            'email'    => 'editor1@almoneer.org',
            'role'     => 'admin',
            'password' => Hash::make('StrongPass123!'),
        ]);

        $editor->forceFill([
            'two_factor_secret'       => (new TotpService())->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->assertTrue($editor->fresh()->hasTwoFactorEnabled());

        // Non-super admin cannot reset another user's 2FA
        $this->actingAs($editor)
            ->post(route('admin.users.reset-2fa', $super))
            ->assertSessionHasErrors('error');

        // Super admin can reset editor's 2FA
        $this->actingAs($super)
            ->post(route('admin.users.reset-2fa', $editor))
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($editor->fresh()->hasTwoFactorEnabled());
    }
}
