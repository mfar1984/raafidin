<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Throwable;

/**
 * Codes from an authenticator app (time-based one-time passwords, RFC 6238): six digits, a new one every 30 seconds.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * A new key, as the 32 letters and digits an authenticator app takes.
     */
    public static function secret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $five) => self::ALPHABET[bindec($five)], str_split($bits, 5)));
    }

    /**
     * The code for one 30-second step.
     */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $step), self::bytes($secret), true);
        $at = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$at]) & 0x7F) << 24) | (ord($hash[$at + 1]) << 16) | (ord($hash[$at + 2]) << 8) | ord($hash[$at + 3]);

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), 30);
    }

    /**
     * The step a typed code belongs to, or null when it is not right. A phone's clock may be half a minute out,
     * so the steps on either side count too. A step at or before $after was used already and is refused.
     */
    public static function match(string $secret, string $typed, ?int $after = null, ?int $time = null): ?int
    {
        $typed = preg_replace('/\s+/', '', $typed);
        if (! preg_match('/^\d{6}$/', $typed)) {
            return null;
        }

        $now = self::step($time);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (($after === null || $step > $after) && hash_equals(self::code($secret, $step), $typed)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * What the QR code holds: the key, with the firm and the person's email as its label in the app.
     */
    public static function uri(string $secret, string $email, string $firm): string
    {
        return 'otpauth://totp/'.rawurlencode($firm.':'.$email).'?secret='.$secret.'&issuer='.rawurlencode($firm).'&algorithm=SHA1&digits=6&period=30';
    }

    /**
     * The QR code as an SVG picture, or null where the server cannot draw one. The key can always be typed by hand.
     */
    public static function qr(string $uri): ?string
    {
        try {
            $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString($uri);

            return trim(preg_replace('/^<\?xml[^>]*\?>/', '', $svg));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Eight single-use codes for signing in without the phone.
     *
     * @return list<string>
     */
    public static function recoveryCodes(): array
    {
        $letters = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $code = '';
            for ($k = 0; $k < 8; $k++) {
                $code .= $letters[random_int(0, strlen($letters) - 1)];
            }
            $codes[] = substr($code, 0, 4).'-'.substr($code, 4);
        }

        return $codes;
    }

    private static function bytes(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret))) as $letter) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $eight) => chr(bindec($eight)), array_filter(str_split($bits, 8), fn (string $b) => strlen($b) === 8)));
    }
}
