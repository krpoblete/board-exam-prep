<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_form_staff_pages(): void
    {
        foreach ([
            '/questions',
            '/questions/create',
            '/questions/import',
            '/topics',
            '/exams',
            '/exams/create',
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_guests_cannot_change_questions_or_exams(): void
    {
        $this->post('/questions/bulk-publish')->assertRedirect(route('login'));
        $this->post('/topics')->assertRedirect(route('login'));
        $this->post('/exams')->assertRedirect(route('login'));
    }
}
