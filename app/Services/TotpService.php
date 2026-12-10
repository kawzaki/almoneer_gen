<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;

/**
 * Pure PHP RFC 6238 TOTP (Time-based One-Time Password) & Recovery Codes service.
 * Compatible with Google Authenticator, Microsoft Authenticator, Apple Passwords, Authy, 2FAS, etc.
 * Zero external Composer dependencies.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const PERIOD = 30;
    private const DIGITS = 6;

    /**
     * Generate a cryptographically secure Base32 secret (default 32 chars = 160 bits).
     */
    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $maxIndex = strlen(self::BASE32_ALPHABET) - 1;

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $maxIndex)];
        }

        return $secret;
    }

    /**
     * Format a Base32 secret into readable 4-character groups for manual entry.
     */
    public function formatSecret(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    /**
     * Build standard otpauth:// provisioning URI for authenticator apps / QR codes.
     */
    public function getProvisioningUri(string $issuer, string $accountName, string $secret): string
    {
        $label = rawurlencode($issuer . ':' . $accountName);
        $params = http_build_query([
            'secret'    => strtoupper($secret),
            'issuer'    => $issuer,
            'algorithm' => 'SHA1',
            'digits'    => self::DIGITS,
            'period'    => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);

        return "otpauth://totp/{$label}?{$params}";
    }

    /**
     * Calculate the 6-digit TOTP code for a given time slice (or current time).
     */
    public function getCode(string $secret, ?int $timeSlice = null): string
    {
        $timeSlice = $timeSlice ?? (int) floor(time() / self::PERIOD);
        $secretKey = $this->base32Decode($secret);

        // Pack time slice as 64-bit big-endian integer
        $timeBytes = pack('N*', 0) . pack('N*', $timeSlice);

        $hmac = hash_hmac('sha1', $timeBytes, $secretKey, true);
        $offset = ord(substr($hmac, -1)) & 0x0F;
        $hashPart = substr($hmac, $offset, 4);

        $value = unpack('N', $hashPart)[1] & 0x7FFFFFFF;
        $modulo = 10 ** self::DIGITS;

        return str_pad((string) ($value % $modulo), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Verify a user-submitted 6-digit TOTP code with clock-skew window & replay protection.
     * Returns the matched time slice integer on success, or null on failure.
     */
    public function verifyCode(string $secret, string $code, int $window = 1, ?int $lastUsedSlice = null): ?int
    {
        $normalized = $this->normalizeDigits($code);
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $normalized)) {
            return null;
        }

        $currentSlice = (int) floor(time() / self::PERIOD);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $slice = $currentSlice + $offset;

            // Replay protection: disallow codes from the same or older used slice
            if ($lastUsedSlice !== null && $slice <= $lastUsedSlice) {
                continue;
            }

            $expected = $this->getCode($secret, $slice);
            if (hash_equals($expected, $normalized)) {
                return $slice;
            }
        }

        return null;
    }

    /**
     * Generate a set of single-use recovery codes (format: XXXX-XXXX).
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        $maxIndex = strlen(self::RECOVERY_ALPHABET) - 1;

        for ($i = 0; $i < $count; $i++) {
            $part1 = '';
            $part2 = '';
            for ($j = 0; $j < 4; $j++) {
                $part1 .= self::RECOVERY_ALPHABET[random_int(0, $maxIndex)];
                $part2 .= self::RECOVERY_ALPHABET[random_int(0, $maxIndex)];
            }
            $codes[] = "{$part1}-{$part2}";
        }

        return $codes;
    }

    /**
     * Hash plaintext recovery codes for safe database storage.
     */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_map(
            fn (string $code) => Hash::make($this->normalizeRecoveryCode($code)),
            $plainCodes
        );
    }

    /**
     * Verify a submitted recovery code against hashed codes.
     * Returns the remaining hashed codes array on match, or null on failure.
     */
    public function consumeRecoveryCode(array $hashedCodes, string $submittedCode): ?array
    {
        $normalized = $this->normalizeRecoveryCode($submittedCode);
        if (strlen($normalized) < 8) {
            return null;
        }

        foreach ($hashedCodes as $index => $hashed) {
            if (is_string($hashed) && Hash::check($normalized, $hashed)) {
                unset($hashedCodes[$index]);
                return array_values($hashedCodes);
            }
        }

        return null;
    }

    /**
     * Convert Arabic/Persian digits to ASCII and strip whitespace/dashes.
     */
    public function normalizeDigits(string $value): string
    {
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $value = str_replace($arabic, $ascii, $value);
        $value = str_replace($persian, $ascii, $value);

        return preg_replace('/[\s\-]+/', '', trim($value)) ?? '';
    }

    /**
     * Normalize recovery code for comparison (uppercase, no spaces/dashes).
     */
    private function normalizeRecoveryCode(string $value): string
    {
        $value = $this->normalizeDigits($value);
        return strtoupper($value);
    }

    /**
     * Decode an RFC 4648 Base32 string to raw binary bytes.
     */
    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');
        if ($secret === '') {
            return '';
        }

        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $len = strlen($secret);
        for ($i = 0; $i < $len; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($val === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
