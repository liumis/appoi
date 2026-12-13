<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Models\Customer;
use App\Services\ClientCustomerImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientCustomerImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_address_is_stored_as_comment(): void
    {
        $importer = app(ClientCustomerImporter::class);

        $processed = $importer->importMany([
            [
                'id' => 2,
                'name' => 'Aivaras',
                'lastname' => 'Karnatka',
                'phone' => '+37061110842',
                'email' => '',
                'address' => 'Ernestos sesės vyras',
                'birth_data' => '1991-09-09',
                'is_achyve' => 0,
                'allow_email_and_sms' => 1,
            ],
            [
                'id' => 15,
                'name' => 'Senas',
                'lastname' => 'Įrašas',
                'phone' => '860000000',
                'email' => null,
                'address' => null,
                'birth_data' => null,
                'is_achyve' => 1,
                'allow_email_and_sms' => 0,
            ],
        ]);

        $this->assertSame(2, $processed);

        $active = Customer::query()->find(2);
        $this->assertNotNull($active);
        $this->assertSame('Aivaras', $active->name);
        $this->assertSame('Karnatka', $active->surname);
        $this->assertSame('Ernestos sesės vyras', $active->comment);
        $this->assertSame('1991-09-09', $active->birthdate?->toDateString());
        $this->assertSame(CustomerStatus::Active, $active->status);
        $this->assertTrue($active->accept_sms);
        $this->assertFalse($active->accept_email);
        $this->assertNull($active->email);

        $archived = Customer::query()->find(15);
        $this->assertNotNull($archived);
        $this->assertSame(CustomerStatus::Archived, $archived->status);
        $this->assertNull($archived->comment);
        $this->assertFalse($archived->accept_sms);

        $active->accept_email = true;
        $active->created_at = '2001-01-01 00:00:00';
        $active->save();

        $importer->importMany([
            [
                'id' => 2,
                'name' => 'Aivaras',
                'lastname' => 'Karnatka',
                'phone' => '+37061110842',
                'email' => 'aivaras@example.test',
                'address' => 'Nauja pastaba',
                'birth_data' => '1991-09-09',
                'is_achyve' => 0,
                'allow_email_and_sms' => 0,
            ],
        ]);

        $active->refresh();
        $this->assertSame('Nauja pastaba', $active->comment);
        $this->assertSame('aivaras@example.test', $active->email);
        $this->assertFalse($active->accept_sms);
        $this->assertTrue($active->accept_email);
        $this->assertSame('2001-01-01 00:00:00', $active->created_at?->format('Y-m-d H:i:s'));
        $this->assertSame(2, Customer::query()->count());
    }
}
