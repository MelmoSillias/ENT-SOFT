<?php

namespace App\Impression\Application\Service;

/**
 * Retire le papier d'un scan de cachet et de signature pour ne garder que l'encre.
 */
final class StampDigitizer
{
    public function digitize(string $binary): string
    {
        if (!function_exists('imagecreatefromstring')) {
            throw new \RuntimeException('L’extension GD est requise pour numériser le cachet.');
        }

        $source = @imagecreatefromstring($binary);
        if (false === $source) {
            throw new \InvalidArgumentException('Image illisible.');
        }

        $source = $this->toTrueColor($source);
        $source = $this->fit($source);
        $paper = $this->paperColor($source);
        $ink = $this->knockOutPaper($source, $paper);
        imagedestroy($source);
        $cropped = $this->cropToInk($ink);
        imagedestroy($ink);

        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        ob_start();
        imagepng($cropped, null, 6);
        imagedestroy($cropped);
        $png = ob_get_clean();
        if (!is_string($png) || $png === '') {
            throw new \RuntimeException('Impossible d’encoder le cachet numérisé.');
        }

        return $png;
    }

    private function toTrueColor(\GdImage $image): \GdImage
    {
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function fit(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        if ($width < 640) {
            return $this->scale($image, min(3.0, 720 / max(1, $width)));
        }
        if ($width > 1400) {
            return $this->scale($image, 1400 / $width);
        }

        return $image;
    }

    private function scale(\GdImage $image, float $factor): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $targetWidth = max(1, (int) round($width * $factor));
        $targetHeight = max(1, (int) round($height * $factor));
        $scaled = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        $transparent = imagecolorallocatealpha($scaled, 0, 0, 0, 127);
        imagefilledrectangle($scaled, 0, 0, $targetWidth, $targetHeight, $transparent);
        imagecopyresampled($scaled, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($image);

        return $scaled;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function paperColor(\GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $band = max(2, min(8, (int) floor(min($width, $height) * 0.04)));
        $reds = [];
        $greens = [];
        $blues = [];
        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                if ($x >= $band && $y >= $band && $x < $width - $band && $y < $height - $band) {
                    continue;
                }
                [$red, $green, $blue] = $this->rgb($image, $x, $y);
                $reds[] = $red;
                $greens[] = $green;
                $blues[] = $blue;
            }
        }
        if ($reds === []) {
            return [255, 255, 255];
        }

        return [$this->percentile($reds, 0.8), $this->percentile($greens, 0.8), $this->percentile($blues, 0.8)];
    }

    /** @param array{0: int, 1: int, 2: int} $paper */
    private function knockOutPaper(\GdImage $image, array $paper): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $out = imagecreatetruecolor($width, $height);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
        imagefilledrectangle($out, 0, 0, $width, $height, $clear);
        [$paperRed, $paperGreen, $paperBlue] = $paper;

        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                $color = imagecolorat($image, $x, $y);
                if ((($color >> 24) & 0x7F) >= 110) {
                    continue;
                }
                $red = ($color >> 16) & 0xFF;
                $green = ($color >> 8) & 0xFF;
                $blue = $color & 0xFF;
                $ratio = min($red / max(1, $paperRed), $green / max(1, $paperGreen), $blue / max(1, $paperBlue));
                $saturation = max($red, $green, $blue) - min($red, $green, $blue);
                $blueness = $blue - (($red + $green) / 2);
                if ($ratio >= 0.93 || ($saturation < 18 && $ratio > 0.82 && $blueness < 12)) {
                    continue;
                }
                $alpha = $ratio < 0.70 ? 1.0 : min(1.0, (0.93 - $ratio) / 0.18);
                if ($saturation < 14 && $alpha < 0.35) {
                    continue;
                }
                $inkRed = $this->unblend($red, $paperRed, $alpha);
                $inkGreen = $this->unblend($green, $paperGreen, $alpha);
                $inkBlue = $this->unblend($blue, $paperBlue, $alpha);
                $gdAlpha = (int) round(127 * (1 - $alpha));
                imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $inkRed, $inkGreen, $inkBlue, $gdAlpha));
            }
        }

        return $out;
    }

    private function cropToInk(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $minX = $width;
        $minY = $height;
        $maxX = 0;
        $maxY = 0;
        $found = false;
        for ($y = 0; $y < $height; ++$y) {
            for ($x = 0; $x < $width; ++$x) {
                if (((imagecolorat($image, $x, $y) >> 24) & 0x7F) > 112) {
                    continue;
                }
                $found = true;
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }
        if (!$found) {
            throw new \InvalidArgumentException('Aucune encre détectée sur le scan. Photographiez le cachet sur un fond clair.');
        }

        $pad = 8;
        $left = max(0, $minX - $pad);
        $top = max(0, $minY - $pad);
        $cropWidth = min($width, $maxX + 1 + $pad) - $left;
        $cropHeight = min($height, $maxY + 1 + $pad) - $top;
        $cropped = imagecreatetruecolor($cropWidth, $cropHeight);
        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        $clear = imagecolorallocatealpha($cropped, 0, 0, 0, 127);
        imagefilledrectangle($cropped, 0, 0, $cropWidth, $cropHeight, $clear);
        imagecopy($cropped, $image, 0, 0, $left, $top, $cropWidth, $cropHeight);

        return $cropped;
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function rgb(\GdImage $image, int $x, int $y): array
    {
        $color = imagecolorat($image, $x, $y);

        return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
    }

    /** @param list<int> $values */
    private function percentile(array $values, float $ratio): int
    {
        sort($values);
        $index = (int) floor((count($values) - 1) * $ratio);

        return $values[$index];
    }

    private function unblend(int $channel, int $paper, float $alpha): int
    {
        return max(0, min(255, (int) round(($channel - $paper * (1 - $alpha)) / $alpha)));
    }
}
