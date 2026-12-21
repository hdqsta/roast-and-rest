<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Module\RoundnessModule;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * QR codes rendered on our own server, so table tokens and QRIS payloads
 * are never sent to a third-party image service.
 */
class QrCode
{
    public static function svg(string $data, int $size = 240): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd);

        // Drop the XML prolog so the markup can be inlined in HTML.
        return trim(preg_replace('/^<\?xml[^>]*\?>/', '', (new Writer($renderer))->writeString($data)));
    }

    /**
     * Table QR in the brand colour with the Roast & Rest symbol in the middle.
     *
     * Only for table links. Never use it for QRIS payloads: some bank and
     * e-wallet scanners are pickier, so payments keep the plain svg() code.
     */
    public static function brandedSvg(string $data, int $size = 240): string
    {
        $margin = 4;

        // Level Q restores up to ~25% of the code, which covers the logo hole.
        $qr = Encoder::encode($data, ErrorCorrectionLevel::Q(), Encoder::DEFAULT_BYTE_MODE_ENCODING);
        $matrix = $qr->getMatrix();
        $modules = $matrix->getWidth();
        $center = $modules / 2;
        $radius = $modules * 0.12;

        // Clear whole modules behind the logo so no dot is cut in half.
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if (hypot($x + 0.5 - $center, $y + 0.5 - $center) < $radius + 0.5) {
                    $matrix->set($x, $y, 0);
                }
            }
        }

        $style = new RendererStyle(
            $size,
            $margin,
            new RoundnessModule(RoundnessModule::MEDIUM),
            new RoundedEye,
            Fill::uniformColor(new Rgb(255, 254, 250), new Rgb(30, 42, 69)), // --color-receipt, --color-ink
        );
        $svg = (new ImageRenderer($style, new SvgImageBackEnd))->render($qr);

        // Nested as vector paths: sharp at any print size, also in a downloaded SVG.
        $logoSize = $size / ($modules + 2 * $margin) * $radius * 1.6;
        $offset = ($size - $logoSize) / 2;
        // Only the drawing is embedded: file metadata uses XML namespaces that are not declared here.
        $logo = preg_replace(
            ['/<metadata\b.*?<\/metadata>/s', '/<svg [^>]*?(viewBox="[^"]+")[^>]*>/'],
            ['', sprintf('<svg class="qr-logo" x="%1$.2F" y="%1$.2F" width="%2$.2F" height="%2$.2F" $1>', $offset, $logoSize)],
            (string) file_get_contents(public_path('img/symbol-mini.svg')),
        );

        return trim(str_replace('</svg>', $logo.'</svg>', preg_replace('/^<\?xml[^>]*\?>/', '', $svg)));
    }
}
