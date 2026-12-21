<?php

namespace App\Support;

use BaconQrCode\Renderer\Eye\EyeInterface;
use BaconQrCode\Renderer\Path\Path;

/**
 * Slightly rounded finder pattern ("mata" QR) for the branded table QR.
 * Keep the radii small: at 1.0 and up, some scanners (tested: OpenCV) stop
 * finding the code.
 */
final class RoundedEye implements EyeInterface
{
    public function getExternalPath(): Path
    {
        // The hole runs the other way round so it stays empty under any fill rule.
        return self::square(new Path, 3.5, 0.6, true)->append(self::square(new Path, 2.5, 0.3, false));
    }

    public function getInternalPath(): Path
    {
        return self::square(new Path, 1.5, 0.3, true);
    }

    private static function square(Path $path, float $h, float $r, bool $clockwise): Path
    {
        $i = $h - $r;

        if ($clockwise) {
            return $path->move(-$i, -$h)
                ->line($i, -$h)->ellipticArc($r, $r, 0, false, true, $h, -$i)
                ->line($h, $i)->ellipticArc($r, $r, 0, false, true, $i, $h)
                ->line(-$i, $h)->ellipticArc($r, $r, 0, false, true, -$h, $i)
                ->line(-$h, -$i)->ellipticArc($r, $r, 0, false, true, -$i, -$h)
                ->close();
        }

        return $path->move(-$i, -$h)
            ->ellipticArc($r, $r, 0, false, false, -$h, -$i)
            ->line(-$h, $i)->ellipticArc($r, $r, 0, false, false, -$i, $h)
            ->line($i, $h)->ellipticArc($r, $r, 0, false, false, $h, $i)
            ->line($h, -$i)->ellipticArc($r, $r, 0, false, false, $i, -$h)
            ->close();
    }
}
