<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSnowTest extends TestCase
{
    use RefreshDatabase;

    public function test_snow_widget_is_on_the_site_page_with_localized_labels(): void
    {
        $html = $this->get('/?lang=ru')->assertOk()->getContent();
        $this->assertStringContainsString('id="snowbtn"', $html);
        $this->assertStringContainsString('Эффект снега: включён', $html);
        $this->assertStringContainsString('Эффект снега: выключен', $html);
    }
}
