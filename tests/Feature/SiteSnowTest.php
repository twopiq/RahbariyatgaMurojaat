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

    public function test_promise_note_is_shown_in_every_language(): void
    {
        foreach (['uz' => 'Avval o‘zimizga yozing', 'ru' => 'Сначала напишите нам', 'en' => 'Write to us first'] as $l => $t) {
            $this->get('/?lang='.$l)->assertOk()->assertSee($t, false);
        }
    }
}
