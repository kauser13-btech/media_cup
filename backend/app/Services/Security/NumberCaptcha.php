<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Self-hosted "type the 4-digit number" CAPTCHA.
 *
 * The code is rendered server-side as a distorted PNG (no text in the DOM), its
 * HMAC is kept in the cache, and every challenge is single-use: it is consumed on
 * the first verification attempt, whether that attempt succeeds or fails.
 */
class NumberCaptcha
{
    private const PREFIX = 'number-captcha:';

    /** @return array{captcha_id: string, image: string, expires_at: string} */
    public function create(): array
    {
        $length = (int) config('voting.number_captcha.length', 4);
        $ttl = (int) config('voting.number_captcha.ttl_seconds', 300);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        $id = (string) Str::uuid();

        Cache::put(self::PREFIX.$id, $this->hash($id, $code), now()->addSeconds($ttl));

        return [
            'captcha_id' => $id,
            'image' => 'data:image/png;base64,'.base64_encode($this->render($code)),
            'expires_at' => now()->addSeconds($ttl)->toIso8601String(),
        ];
    }

    /** Verifies and consumes the challenge. */
    public function verify(?string $id, ?string $answer): bool
    {
        if (! $id || ! is_string($answer) || ! Str::isUuid($id)) {
            return false;
        }
        $expected = Cache::pull(self::PREFIX.$id);   // single use
        if (! $expected) {
            return false;
        }

        return hash_equals($expected, $this->hash($id, preg_replace('/\D/', '', $answer)));
    }

    private function hash(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.'|'.$code, (string) config('app.key'));
    }

    /** Draws the digits with random offsets, sizes, colours, noise lines and dots. */
    private function render(string $code): string
    {
        $w = 200;
        $h = 70;
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, random_int(238, 250), random_int(238, 250), random_int(240, 252)));

        // background noise
        for ($i = 0; $i < 6; $i++) {
            $c = imagecolorallocate($img, random_int(150, 210), random_int(150, 210), random_int(150, 210));
            imagesetthickness($img, random_int(1, 2));
            imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $c);
        }
        for ($i = 0; $i < 350; $i++) {
            $c = imagecolorallocate($img, random_int(120, 220), random_int(120, 220), random_int(120, 220));
            imagesetpixel($img, random_int(0, $w - 1), random_int(0, $h - 1), $c);
        }

        // digits: draw each glyph small with the built-in font, then scale it up onto the canvas
        $slot = (int) (($w - 20) / strlen($code));
        foreach (str_split($code) as $i => $digit) {
            $glyph = imagecreatetruecolor(12, 18);
            $bg = imagecolorallocatealpha($glyph, 0, 0, 0, 127);
            imagealphablending($glyph, false);
            imagefill($glyph, 0, 0, $bg);
            imagesavealpha($glyph, true);
            $ink = imagecolorallocate($glyph, random_int(10, 60), random_int(20, 70), random_int(80, 140));
            imagestring($glyph, 5, 2, 1, $digit, $ink);

            $scale = random_int(30, 38) / 10;
            $dw = (int) (12 * $scale);
            $dh = (int) (18 * $scale);
            $x = 10 + $i * $slot + random_int(0, max(0, $slot - $dw));
            $y = random_int(2, max(2, $h - $dh - 2));
            $rotated = imagerotate($glyph, random_int(-18, 18), $bg);
            imagealphablending($img, true);
            imagecopyresampled($img, $rotated, $x, $y, 0, 0, $dw, $dh, imagesx($rotated), imagesy($rotated));
            imagedestroy($glyph);
            imagedestroy($rotated);
        }

        // foreground strike-through lines
        for ($i = 0; $i < 3; $i++) {
            $c = imagecolorallocate($img, random_int(40, 120), random_int(40, 120), random_int(90, 160));
            imagesetthickness($img, 2);
            imageline($img, 0, random_int(10, $h - 10), $w, random_int(10, $h - 10), $c);
        }

        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
