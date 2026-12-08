<?php

namespace App\Tests\Unit\Impression;

use App\Impression\Application\Service\StampDigitizer;
use PHPUnit\Framework\TestCase;

final class StampDigitizerTest extends TestCase
{
    public function testPaperIsRemovedAndBlueInkStays(): void
    {
        $source = imagecreatetruecolor(90, 60);
        $paper = imagecolorallocate($source, 196, 196, 200);
        imagefilledrectangle($source, 0, 0, 89, 59, $paper);
        $ink = imagecolorallocate($source, 36, 78, 150);
        imagefilledellipse($source, 58, 32, 34, 34, $ink);
        ob_start();
        imagepng($source);
        imagedestroy($source);
        $png = (new StampDigitizer())->digitize(ob_get_clean());

        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);
        self::assertGreaterThan(20, imagesx($image));
        self::assertSame(127, (imagecolorat($image, 0, 0) >> 24) & 0x7F);
        $opaqueBlue = false;
        for ($y = 0; $y < imagesy($image); ++$y) {
            for ($x = 0; $x < imagesx($image); ++$x) {
                $color = imagecolorat($image, $x, $y);
                $alpha = ($color >> 24) & 0x7F;
                $blue = $color & 0xFF;
                $red = ($color >> 16) & 0xFF;
                if ($alpha < 20 && $blue > $red + 20) {
                    $opaqueBlue = true;
                    break 2;
                }
            }
        }
        self::assertTrue($opaqueBlue);
        imagedestroy($image);
    }

    public function testBlankPaperIsRejected(): void
    {
        $source = imagecreatetruecolor(40, 30);
        imagefilledrectangle($source, 0, 0, 39, 29, imagecolorallocate($source, 250, 250, 250));
        ob_start();
        imagepng($source);
        imagedestroy($source);
        $this->expectException(\InvalidArgumentException::class);
        (new StampDigitizer())->digitize(ob_get_clean());
    }
}
