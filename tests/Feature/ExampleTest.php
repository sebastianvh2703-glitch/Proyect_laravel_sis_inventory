<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_store_usuario_requires_at_least_one_programa(): void
    {
        $rules = (new \App\Http\Requests\Usuario\StoreUsuarioRequest())->rules();

        $this->assertArrayHasKey('programas', $rules);
        $this->assertContains('required_without:dependencias', $rules['programas']);
        $this->assertContains('array', $rules['programas']);
        $this->assertContains('min:1', $rules['programas']);
    }
}
