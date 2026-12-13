<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Services\Espbi\EspbiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class EspbiClientKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_pub_client_uses_the_saved_private_key(): void
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 1024,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($key, $pem);

        CompanySetting::query()->create([
            'name' => 'UAB Dantida',
            'jar' => '144977842',
            'organization_id' => '1000141149',
            'environment' => 'pub',
            'private_key' => $pem,
        ]);

        $opened = (new ReflectionMethod(EspbiClient::class, 'openKey'))
            ->invoke(EspbiClient::pub());

        $this->assertNotFalse($opened);
    }
}
