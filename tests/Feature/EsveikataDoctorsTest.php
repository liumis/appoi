<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CompanySetting;
use App\Models\User;
use App\Services\Espbi\EspbiClient;
use App\Services\Espbi\EspbiException;
use App\Services\Espbi\EspbiResponse;
use App\Services\Espbi\EsveikataDoctors;
use App\Services\Espbi\PractitionerDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class EsveikataDoctorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_from_settings_uses_the_saved_environment(): void
    {
        $setting = CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'environment' => 'production',
            'private_key' => 'test-key',
            'espbi_enabled' => true,
        ]);

        $client = EspbiClient::fromSettings($setting);
        $baseUrl = (new \ReflectionProperty(EspbiClient::class, 'baseUrl'))->getValue($client);

        $this->assertSame('https://ws.esveikata.lt/cxf', $baseUrl);
        $this->assertSame('1000101345', $client->departmentId());

        $setting->environment = 'training';
        $client = EspbiClient::fromSettings($setting);
        $baseUrl = (new \ReflectionProperty(EspbiClient::class, 'baseUrl'))->getValue($client);

        $this->assertSame('https://ws-mokymai.esveikata.lt/cxf', $baseUrl);
        $this->assertSame('1000141149', $client->departmentId());

        $setting->environment = 'pub';
        $client = EspbiClient::fromSettings($setting);

        $this->assertSame('1000141149', $client->departmentId());

        $setting->environment = 'production';
        $setting->organization_id = '1000141149';
        $client = EspbiClient::fromSettings($setting);

        $this->assertSame('1000141149', $client->departmentId());
    }

    public function test_practitioner_directory_reads_every_page(): void
    {
        $client = $this->createMock(EspbiClient::class);
        $client->method('departmentId')->willReturn('1000101345');
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function (string $path, string $requestorId): EspbiResponse {
                $this->assertSame('5151885661', $requestorId);

                if (str_contains($path, 'page=2')) {
                    return new EspbiResponse(200, '', $this->bundle([
                        ['id' => '8673096758', 'given' => 'Karolis', 'family' => 'Gairionis', 'qualification' => 'Gydytojas odontologas'],
                    ]), '');
                }

                $this->assertStringContainsString('/Practitioner?organization=1000101345', $path);

                return new EspbiResponse(200, '', $this->bundle([
                    ['id' => '5151885661', 'given' => 'Agnė', 'family' => 'Markevičienė', 'qualification' => 'Gydytojas odontologas'],
                ], 'https://ws.esveikata.lt/cxf/Practitioner?organization=1000101345&page=2'), '');
            });

        $people = (new PractitionerDirectory($client))->all('5151885661');

        $this->assertSame(['Agnė Markevičienė', 'Karolis Gairionis'], array_column($people, 'name'));
        $this->assertSame(['5151885661', '8673096758'], array_column($people, 'id'));
    }

    public function test_failed_list_includes_the_organization(): void
    {
        $client = $this->createMock(EspbiClient::class);
        $client->method('departmentId')->willReturn('1000141149');
        $client->method('get')->willReturn(new EspbiResponse(500, '', '<display value="Data access exception occured"/>', ''));

        $this->expectException(EspbiException::class);
        $this->expectExceptionMessage('org. 1000141149');

        (new PractitionerDirectory($client))->all('1152960501');
    }

    public function test_list_matches_local_users_and_needs_a_requestor_number(): void
    {
        $admin = User::factory()->create([
            'roles' => [UserRole::Admin],
            'espbi_practitioner_id' => null,
        ]);
        $this->actingAs($admin);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Nėra ESPBI numerio, kuriuo būtų galima paprašyti gydytojų sąrašo.');
        (new EsveikataDoctors($this->createMock(EspbiClient::class)))->list();
    }

    public function test_list_attaches_the_local_user_name(): void
    {
        $admin = User::factory()->create([
            'roles' => [UserRole::Admin],
            'name' => 'Admin',
            'surname' => null,
            'espbi_practitioner_id' => '5151885661',
        ]);
        User::factory()->create([
            'roles' => [UserRole::Doctor],
            'name' => 'Agnė',
            'surname' => 'Markevičienė',
            'espbi_practitioner_id' => '5151885661',
        ]);
        $this->actingAs($admin);

        $client = $this->createMock(EspbiClient::class);
        $client->method('departmentId')->willReturn('1000101345');
        $client->method('get')->willReturn(new EspbiResponse(200, '', $this->bundle([
            ['id' => '5151885661', 'given' => 'Agnė', 'family' => 'Markevičienė', 'qualification' => 'Gydytojas odontologas'],
        ]), ''));

        $people = (new EsveikataDoctors($client))->list();

        $this->assertCount(1, $people);
        $this->assertSame('5151885661', $people[0]['id']);
        $this->assertSame('Admin, Agnė Markevičienė', $people[0]['local']);
    }

    public function test_list_retries_with_another_saved_number_when_the_first_belongs_to_another_organization(): void
    {
        $admin = User::factory()->create([
            'roles' => [UserRole::Admin],
            'espbi_practitioner_id' => '1152960501',
        ]);
        User::factory()->create([
            'roles' => [UserRole::Doctor],
            'espbi_practitioner_id' => '5151885661',
        ]);
        $this->actingAs($admin);

        $client = $this->createMock(EspbiClient::class);
        $client->method('departmentId')->willReturn('1000101345');
        $client->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(function (string $path, string $requestorId): EspbiResponse {
                if ($requestorId === '1152960501') {
                    return new EspbiResponse(400, '', '<display value="Bandote gudrauti! (pvz., nesutampa nurodyto specialisto atstovaujama įstaiga su siunčiamoje užklausoje nurodyta įstaiga.)"/>', '');
                }

                $this->assertSame('5151885661', $requestorId);

                return new EspbiResponse(200, '', $this->bundle([
                    ['id' => '5151885661', 'given' => 'Agnė', 'family' => 'Markevičienė', 'qualification' => 'Gydytojas odontologas'],
                ]), '');
            });

        $people = (new EsveikataDoctors($client))->list();

        $this->assertCount(1, $people);
        $this->assertSame('5151885661', $people[0]['id']);
    }

    /**
     * @param  list<array{id: string, given: string, family: string, qualification: string}>  $people
     */
    private function bundle(array $people, ?string $next = null): string
    {
        $entries = '';

        foreach ($people as $person) {
            $entries .= '<entry><id>Practitioner/'.$person['id'].'</id><content>'
                .'<Practitioner xmlns="http://hl7.org/fhir">'
                .'<name><given value="'.$person['given'].'"/><family value="'.$person['family'].'"/></name>'
                .'<qualification><code><coding>'
                .'<system value="http://esveikata.lt/classifiers/QualificationCode"/>'
                .'<code value="226101"/><display value="'.$person['qualification'].'"/>'
                .'</coding></code></qualification>'
                .'</Practitioner></content></entry>';
        }

        $link = $next === null ? '' : '<link><relation value="next"/><url value="'.$next.'"/></link>';

        return '<feed xmlns="http://www.w3.org/2005/Atom">'.$link.$entries.'</feed>';
    }
}
