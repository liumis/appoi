<?php

namespace Tests\Feature;

use App\Filament\Resources\Diagnoses\Pages\ListDiagnoses;
use App\Filament\Resources\DiagnosisTypes\Pages\ListDiagnosisTypes;
use App\Filament\Resources\HelpTypes\Pages\ListHelpTypes;
use App\Filament\Resources\Prescriptions\Pages\ListPrescriptions;
use App\Filament\Resources\PrescriptionTypes\Pages\ListPrescriptionTypes;
use App\Filament\Resources\ReferralTypes\Pages\ListReferralTypes;
use App\Models\CatalogItem;
use App\Models\CompanySetting;
use App\Models\Diagnosis;
use App\Models\Log;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_adds_new_diagnoses_and_refreshes_changed_names(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        Diagnosis::query()->create(['code' => 'K02.0', 'name' => 'Senas pavadinimas']);
        Diagnosis::query()->create(['code' => 'Z99.9', 'name' => 'Vietinė']);

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/tlk-10-am' => Http::response([
                'items' => [
                    ['DISPLAY_CODE' => 'K02.0', 'DISPLAY_NAME' => 'Ėduonis emalio ribose'],
                    ['CODE' => 'K02.1', 'TITLE' => 'Dentino ėduonis'],
                ],
            ]),
        ]);

        Livewire::test(ListDiagnoses::class)->call('updateFromEsveikata');

        $this->assertSame('Ėduonis emalio ribose', Diagnosis::query()->where('code', 'K02.0')->value('name'));
        $this->assertSame('Dentino ėduonis', Diagnosis::query()->where('code', 'K02.1')->value('name'));
        $this->assertSame('Vietinė', Diagnosis::query()->where('code', 'Z99.9')->value('name'));
        $this->assertSame(3, Diagnosis::query()->count());
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_DIAGNOSES_GET, true);
    }

    public function test_update_imports_dental_codes_from_the_tlk_tree_and_skips_chapters(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        Diagnosis::query()->create(['code' => '74955', 'name' => 'VIRŠKINIMO SISTEMOS LIGOS']);

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/tlk-10-am' => Http::response([
                'total' => 1,
                'items' => [
                    [
                        'ID' => '74955',
                        'TITLE' => 'VIRŠKINIMO SISTEMOS LIGOS',
                        'SUBTITLE' => '(K00-K93)',
                        'TLK-10-AM_SEKCIJU_IRASAI' => [
                            [
                                'SUBTITLE' => '(K00-K14)',
                                'TLK-10-AM_SKIRTINGU_LYGIU_KODU_IRASAI' => [
                                    ['CODE' => 'K02.1', 'TITLE' => 'Dentino ėduonis', 'IS_DELETED' => ''],
                                    ['CODE' => 'K02.2', 'TITLE' => 'Panaikinta', 'IS_DELETED' => '1'],
                                ],
                            ],
                            [
                                'SUBTITLE' => '(K20-K31)',
                                'TLK-10-AM_SKIRTINGU_LYGIU_KODU_IRASAI' => [
                                    ['CODE' => 'K21', 'TITLE' => 'Gastroezofaginio refliukso liga', 'IS_DELETED' => ''],
                                ],
                            ],
                        ],
                    ],
                ],
            ]),
        ]);

        Livewire::test(ListDiagnoses::class)->call('updateFromEsveikata');

        $this->assertSame('Dentino ėduonis', Diagnosis::query()->where('code', 'K02.1')->value('name'));
        $this->assertNull(Diagnosis::query()->where('code', 'K02.2')->value('name'));
        $this->assertNull(Diagnosis::query()->where('code', 'K21')->value('name'));
        $this->assertSame('VIRŠKINIMO SISTEMOS LIGOS', Diagnosis::query()->where('code', '74955')->value('name'));
    }

    public function test_update_adds_new_prescriptions_from_the_medication_classifier(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey(), 'training');

        Prescription::query()->create(['external_id' => '100', 'name' => 'Senas vaistas']);

        Http::fake([
            'https://ws-mokymai.esveikata.lt/cxf/Classifiers/medication' => Http::response([
                'items' => [
                    ['ID' => '100', 'PAVADINIMAS' => 'Ibuprofenas'],
                    ['ID' => '200', 'PAVADINIMAS' => 'Amoksicilinas'],
                ],
            ]),
        ]);

        Livewire::test(ListPrescriptions::class)->call('updateFromEsveikata');

        $this->assertSame('Ibuprofenas', Prescription::query()->where('external_id', '100')->value('name'));
        $this->assertSame('Amoksicilinas', Prescription::query()->where('external_id', '200')->value('name'));
        Http::assertSentCount(1);
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_PRESCRIPTIONS_GET, true);
    }

    public function test_update_keeps_a_name_changed_in_the_interface(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        $item = CatalogItem::query()->create([
            'catalog' => CatalogItem::HELP_TYPE,
            'code' => 'planned',
            'name' => 'Planinė',
        ]);

        Livewire::test(ListHelpTypes::class)->call('saveEsveikataName', $item->id, 'name', 'Planinis vizitas');

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/encounter-service-type' => Http::response([
                'items' => [
                    ['DISPLAY_CODE' => 'planned', 'DISPLAY_NAME' => 'Planinė pagalba'],
                ],
            ]),
        ]);

        Livewire::test(ListHelpTypes::class)->call('updateFromEsveikata');

        $item->refresh();
        $this->assertSame('Planinis vizitas', $item->name);
        $this->assertTrue($item->name_edited);
    }

    public function test_update_imports_one_encounter_classifier_without_touching_the_others(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        CatalogItem::query()->create([
            'catalog' => CatalogItem::HELP_TYPE,
            'code' => 'planned',
            'name' => 'Senas pavadinimas',
        ]);
        CatalogItem::query()->create([
            'catalog' => CatalogItem::ARRIVAL_EVENT,
            'code' => 'ambulatory',
            'name' => 'Ambulatorinis apsilankymas',
        ]);

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/encounter-service-type' => Http::response([
                'items' => [
                    ['DISPLAY_CODE' => 'planned', 'DISPLAY_NAME' => 'Planinė pagalba'],
                    ['DISPLAY_CODE' => 'other', 'DISPLAY_NAME' => 'Kita'],
                ],
            ]),
        ]);

        Livewire::test(ListHelpTypes::class)
            ->call('updateFromEsveikata')
            ->assertCanSeeTableRecords(CatalogItem::query()->where('catalog', CatalogItem::HELP_TYPE)->get())
            ->assertCanNotSeeTableRecords(CatalogItem::query()->where('catalog', CatalogItem::ARRIVAL_EVENT)->get());

        $this->assertSame('Planinė pagalba', CatalogItem::query()->where('catalog', CatalogItem::HELP_TYPE)->where('code', 'planned')->value('name'));
        $this->assertSame('Kita', CatalogItem::query()->where('catalog', CatalogItem::HELP_TYPE)->where('code', 'other')->value('name'));
        $this->assertSame(1, CatalogItem::query()->where('catalog', CatalogItem::ARRIVAL_EVENT)->count());
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_HELP_TYPES_GET, true);
    }

    public function test_update_imports_diagnosis_types_from_esveikata(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/condition-diagnosis-type' => Http::response([
                'items' => [
                    ['DISPLAY_CODE' => 'primary', 'DISPLAY_NAME' => 'Pagrindinė'],
                    ['DISPLAY_CODE' => 'secondary', 'DISPLAY_NAME' => 'Lydinti'],
                ],
            ]),
        ]);

        Livewire::test(ListDiagnosisTypes::class)->call('updateFromEsveikata');

        $this->assertSame(
            ['Lydinti', 'Pagrindinė'],
            CatalogItem::query()->where('catalog', CatalogItem::DIAGNOSIS_TYPE)->orderBy('name')->pluck('name')->all(),
        );
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_DIAGNOSIS_TYPES_GET, true);
    }

    public function test_update_imports_dental_referral_types_from_the_profession_classifier(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey(), specialtyCodes: '2261');

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/qualification-code' => Http::response([
                'items' => [
                    ['Kodas_LPK_2012' => '2261', 'Pavadinimas_LPK_2012' => 'Gydytojai odontologai'],
                    ['Kodas_LPK_2012' => '226101', 'Pavadinimas_LPK_2012' => 'Gydytojas odontologas'],
                    ['Kodas_LPK_2012' => '226108', 'Pavadinimas_LPK_2012' => 'Gydytojas burnos, veido ir žandikaulių chirurgas'],
                    ['Kodas_LPK_2012' => '226109', 'Pavadinimas_LPK_2012' => 'Mokslo darbuotojas {odontologija}'],
                    ['Kodas_LPK_2012' => '226205', 'Pavadinimas_LPK_2012' => 'Vaistininkas'],
                ],
            ]),
        ]);

        Livewire::test(ListReferralTypes::class)->call('updateFromEsveikata');

        $this->assertSame(
            ['226101', '226108', '226109'],
            CatalogItem::query()->where('catalog', CatalogItem::REFERRAL_TYPE)->orderBy('code')->pluck('code')->all(),
        );
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_REFERRAL_TYPES_GET, true);
    }

    public function test_update_imports_only_the_specialty_chosen_in_settings(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey(), specialtyCodes: '2262');

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/qualification-code' => Http::response([
                'items' => [
                    ['Kodas_LPK_2012' => '2261', 'Pavadinimas_LPK_2012' => 'Gydytojai odontologai'],
                    ['Kodas_LPK_2012' => '226101', 'Pavadinimas_LPK_2012' => 'Gydytojas odontologas'],
                    ['Kodas_LPK_2012' => '2262', 'Pavadinimas_LPK_2012' => 'Vaistininkai'],
                    ['Kodas_LPK_2012' => '226205', 'Pavadinimas_LPK_2012' => 'Vaistininkas'],
                ],
            ]),
        ]);

        Livewire::test(ListReferralTypes::class)->call('updateFromEsveikata');

        $this->assertSame(
            ['226205'],
            CatalogItem::query()->where('catalog', CatalogItem::REFERRAL_TYPE)->orderBy('code')->pluck('code')->all(),
        );
    }

    public function test_referral_update_without_a_specialty_code_does_not_call_esveikata(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());
        Http::fake();

        Livewire::test(ListReferralTypes::class)
            ->call('updateFromEsveikata')
            ->assertNotified('Nustatymuose nėra specialybės kodo.');

        Http::assertNothingSent();
        $this->assertSame(0, CatalogItem::query()->where('catalog', CatalogItem::REFERRAL_TYPE)->count());
    }

    public function test_update_imports_prescription_types_and_keeps_the_other_product(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company($this->privateKey());

        Http::fake([
            'https://ws.esveikata.lt/cxf/Classifiers/medication-prescription-type' => Http::response([
                'items' => [
                    ['DISPLAY_CODE' => 'va', 'DISPLAY_NAME' => 'Vaistas'],
                    ['DISPLAY_CODE' => 'mpa', 'DISPLAY_NAME' => 'Medicininė priemonė akiniai/lęšiai'],
                ],
            ]),
        ]);

        Livewire::test(ListPrescriptionTypes::class)->call('updateFromEsveikata');

        $this->assertSame(
            [
                'kp' => 'Kitas produktas',
                'mpa' => 'Medicininė priemonė akiniai/lęšiai',
                'va' => 'Vaistas',
            ],
            CatalogItem::query()->where('catalog', CatalogItem::PRESCRIPTION_TYPE)->orderBy('code')->pluck('name', 'code')->all(),
        );
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_PRESCRIPTION_TYPES_GET, true);
    }

    public function test_update_without_a_private_key_does_not_call_esveikata(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->company(null);
        Http::fake();

        Livewire::test(ListDiagnoses::class)->call('updateFromEsveikata');

        Http::assertNothingSent();
        $this->assertSame(0, Diagnosis::query()->count());
        $this->assertEsveikataLog($user, Log::ACTION_ESVEIKATA_DIAGNOSES_GET, false);
    }

    private function assertEsveikataLog(User $user, string $action, bool $success): void
    {
        $log = Log::query()->where('action', $action)->first();

        $this->assertNotNull($log);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($user->email, $log->username);
        $this->assertSame($success, $log->success);
        $this->assertNotNull($log->created_at);
        $this->assertNotNull($log->ip);
        $this->assertNotNull($log->user_agent);
    }

    private function company(?string $privateKey, string $environment = 'production', ?string $specialtyCodes = null): void
    {
        CompanySetting::query()->create([
            'name' => 'UAB "Dantida"',
            'jar' => '144977842',
            'organization_id' => '1000101345',
            'ipr_reception_id' => '33592',
            'specialty_codes' => $specialtyCodes,
            'environment' => $environment,
            'private_key' => $privateKey,
        ]);
    }

    private function privateKey(): string
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($key, $pem);

        return $pem;
    }
}
