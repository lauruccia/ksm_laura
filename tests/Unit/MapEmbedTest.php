<?php

namespace Tests\Unit;

use App\Support\MapEmbed;
use PHPUnit\Framework\TestCase;

class MapEmbedTest extends TestCase
{
    public function test_l_incorporamento_di_google_maps_si_ricostruisce(): void
    {
        $html = MapEmbed::clean('<iframe src="https://www.google.com/maps/embed?pb=!1m18" width="600" onload="alert(1)"></iframe>');

        $this->assertStringContainsString('src="https://www.google.com/maps/embed?pb=!1m18"', $html);
        $this->assertStringNotContainsString('onload', $html);
        $this->assertStringNotContainsString('alert', $html);
    }

    public function test_un_indirizzo_nudo_di_google_maps_basta(): void
    {
        $this->assertNotNull(MapEmbed::clean('https://www.google.com/maps/embed?pb=abc'));
    }

    public function test_altri_siti_e_script_vengono_scartati(): void
    {
        foreach ([
            '<script>alert(1)</script>',
            '<iframe src="https://evil.example/maps/embed"></iframe>',
            '<iframe src="javascript:alert(1)"></iframe>',
            'https://www.google.com.evil.example/maps/embed',
            'https://www.google.com@evil.example/maps/embed',
            'http://www.google.com/maps/embed',
            'https://www.google.com/search?q=x',
        ] as $input) {
            $this->assertNull(MapEmbed::clean($input), $input);
        }
    }

    public function test_vuoto_resta_vuoto(): void
    {
        $this->assertNull(MapEmbed::clean(null));
        $this->assertNull(MapEmbed::clean('  '));
    }
}
