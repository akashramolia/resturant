<?php

declare(strict_types=1);

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

final class Qr
{
    /** An <img> with the QR code as an SVG data URI (text is escaped by the encoder, not printed). */
    public static function img(string $text, int $size = 280): string
    {
        if ($text === '') {
            return '';
        }
        $uri = (new QRCode(new QROptions(['eccLevel' => EccLevel::L, 'addQuietzone' => true])))->render($text);

        return '<img src="'.e($uri).'" alt="QR code" width="'.$size.'" height="'.$size.'">';
    }
}
