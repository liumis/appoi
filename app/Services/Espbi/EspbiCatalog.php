<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Kodai, kuriuos PUB testas jau naudoja.
 * Tai nėra pilni ESPBI klasifikatoriai. TLK-10-AM ir kvalifikacijų sąrašai čia yra odontologijos darbo rinkinys.
 */
class EspbiCatalog
{
    /**
     * TLK-10-AM kodai, kuriuos galima įrašyti į diagnozę.
     *
     * @return array<string, string>
     */
    public function diagnosisCodes(): array
    {
        return [
            'K02.0' => 'Ėduonis emalio ribose',
            'K02.1' => 'Dentino ėduonis',
            'K02.2' => 'Cemento ėduonis',
            'K02.9' => 'Dantų ėduonis, nepatikslintas',
            'K04.0' => 'Pulpitas',
            'K04.1' => 'Pulpos nekrozė',
            'K05.0' => 'Ūminis gingivitas',
            'K05.1' => 'Lėtinis gingivitas',
            'K08.1' => 'Dantų netekimas dėl nelaimingo atsitikimo, pašalinimo ar periodonto ligos',
            'K08.3' => 'Retinuota danties šaknis',
        ];
    }

    /**
     * Diagnozės tipas dokumente: pagrindinė arba lydinti.
     *
     * @return array<string, string>
     */
    public function diagnosisTypes(): array
    {
        return [
            'primary' => 'Pagrindinė',
            'secondary' => 'Lydinti',
        ];
    }

    /**
     * Siuntimo gavėjo kvalifikacija.
     * Pačiame siuntime Order.type visada yra 1, „Siuntimo konsultuoti, tirti ir gydyti skyrimas“.
     * Sąrašas pasirenka, pas kokį specialistą siunčiama.
     *
     * @return array<string, string>
     */
    public function referralTypes(): array
    {
        return [
            '226101' => 'Gydytojas odontologas',
            '226102' => 'Gydytojas burnos chirurgas',
            '226103' => 'Gydytojas ortodontas',
            '226104' => 'Gydytojas periodontologas',
            '226105' => 'Gydytojas endodontologas',
            '226106' => 'Gydytojas odontologas ortopedas',
            '226107' => 'Gydytojas vaikų odontologas',
        ];
    }

    /**
     * ESPBI recepto tipo kodas. Dokumento tipas visada EREC01, o šis kodas nurodo produkto rūšį.
     * „va“ nurodo produktą iš vietinio vaistų registro.
     *
     * @return array<string, array{title: string, usable: bool}>
     */
    public function prescriptionTypes(): array
    {
        return [
            'kp' => ['title' => 'Kitas produktas', 'usable' => true],
            'mp' => ['title' => 'Maisto papildas', 'usable' => true],
            'ev' => ['title' => 'Ekstemporalus vaistas', 'usable' => true],
            'mpp' => ['title' => 'Medicininės pagalbos priemonė', 'usable' => true],
            'vv' => ['title' => 'Vardinis vaistas', 'usable' => true],
            'va' => ['title' => 'Vaistas', 'usable' => true],
            'mpa' => ['title' => 'Akiniai ar lęšiai', 'usable' => true],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function clinicalStatuses(): array
    {
        return [
            '55561003' => 'Aktyvi',
            '90734009' => 'Lėtinė',
            '255227004' => 'Pasikartojanti',
            '7087005' => 'Protarpinė',
            '413322009' => 'Išspręsta',
            '73425007' => 'Panaikinta',
            '410516002' => 'Paneigta',
        ];
    }

    /**
     * @return list<string>
     */
    public function closedStatuses(): array
    {
        return ['413322009', '73425007', '410516002'];
    }

    /**
     * @return array<string, string>
     */
    public function verificationStatuses(): array
    {
        return [
            'unconfirmed' => 'Įtariama',
            'confirmed' => 'Patvirtinta',
            'refuted' => 'Paneigta/Atmesta',
            'entered-in-error' => 'Įvesta per klaidą',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function severities(): array
    {
        return [
            '255604002' => 'Lengvas',
            '6736007' => 'Vidutinis',
            '371923003' => 'Lengvas arba vidutinio sunkumo',
            '371924009' => 'Vidutinio sunkumo arba sunkus',
            '24484000' => 'Sunkus',
            '442452003' => 'Pavojus gyvybei',
        ];
    }
}
