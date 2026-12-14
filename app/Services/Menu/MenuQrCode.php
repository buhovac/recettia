<?php

namespace App\Services\Menu;

use App\Models\WeeklyMenu;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR code of a public menu, drawn on the server as SVG with
 * bacon/bacon-qr-code (the library Fortify already uses for two-factor codes).
 * No outside QR service is called, so the menu link never leaves the server.
 */
class MenuQrCode
{
    public function url(WeeklyMenu $menu): string
    {
        return route('menus.public', $menu->qr_token);
    }

    public function svg(WeeklyMenu $menu, int $size = 240): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd)))
            ->writeString($this->url($menu));

        // Drops the XML declaration, so the SVG can sit inside an HTML page.
        return trim(substr($svg, (int) strpos($svg, "\n") + 1));
    }
}
