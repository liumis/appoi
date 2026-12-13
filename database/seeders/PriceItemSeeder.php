<?php

namespace Database\Seeders;

use App\Models\PriceItem;
use Illuminate\Database\Seeder;

class PriceItemSeeder extends Seeder
{
    /**
     * Published price list from https://www.dantida.lt/kainos/
     * A single number is a fixed price. A pair is the range; the default is the lower price.
     * "nuo" prices are stored as that floor, because the page gives no ceiling.
     *
     * @return array<string, list<array{0: string, 1: int|float, 2: int|float}>>
     */
    public static function catalog(): array
    {
        return [
            'Dantų gydymas' => [
                ['Plombavimas kompozitu', 78, 89],
                ['Priekinio danties (estetinis) plombavimas', 120, 200],
                ['Danties karieso gydymas be gręžimo ICON', 90, 120],
                ['Vieno šaknies kanalo paruošimas', 50, 50],
                ['Vieno šaknies kanalo plombavimas', 50, 50],
            ],
            'Burnos chirurgija' => [
                ['Danties šalinimas', 50, 70],
                ['Protinio danties šalinimas', 70, 90],
                ['Operacinis protinio danties šalinimas', 90, 150],
                ['Implantacija Straumann grupės Neodent implantais', 550, 550],
                ['Implantacija Straumann Roxolid implantais', 650, 650],
                ['Implantacija Straumann Roxolid SLActive implantais', 700, 700],
                ['Implantacija Nobel Biocare implantais', 650, 650],
                ['Kaulo augmentacija implantacijos metu', 150, 400],
                ['Kaulo augmentacija estetinėje zonoje vienmomentės implantacijos metu', 200, 200],
                ['Lateralinė kaulo augmentacija', 800, 800],
                ['Sinuso pakėlimas', 800, 800],
                ['Gijimo galvutės užsukimas', 50, 60],
            ],
            'Dantų protezavimas' => [
                ['Laikinas vainikėlis', 70, 70],
                ['Metalo keramikos vainikėlis', 350, 350],
                ['Cirkonio keramikos vainikėlis ant danties', 420, 420],
                ['Estetinis protezavimas laminatėmis', 550, 550],
                ['Protezavimas ant implanto (be atramos)', 420, 420],
                ['Atrama', 80, 80],
                ['Keramikinis (Emax) užklotas/vainikėlis', 550, 550],
                ['Plokštelė (dalinė)', 240, 360],
                ['Plokštelė (pilna)', 400, 400],
                ['Atspaudas kapai', 20, 20],
                ['Kapa nuo bruksizmo', 120, 120],
            ],
            'Gydytojo endodontologo paslaugos' => [
                ['Danties įvertinimas mikroskopu', 50, 70],
                ['Lūžgalio fragmento, SPK pašalinimas iš kanalo', 100, 150],
                ['Dentiklo pašalinimas', 15, 45],
                ['Perforacijų diagnostika ir gydymas', 100, 150],
                ['Nepraeinamų, komplikuotų, obliteruotų kanalų gydymas', 150, 250],
                ['Kanalo praėjimas (pergydymo atveju)', 90, 90],
                ['Kanalo formavimas (pergydymo atveju)', 90, 90],
                ['Kanalo plombavimas karšta gutaperčia', 90, 90],
                ['Kanalo plombavimas MTA', 45, 60],
                ['Danties plombavimas biodentinu', 45, 50],
            ],
            'Bendrosios paslaugos' => [
                ['Gydytojo terapeuto konsultacija', 25, 25],
                ['Gydytojo specialisto konsultacija', 35, 50],
                ['Dentalinė rentgeno nuotrauka', 10, 10],
                ['Panoraminė rentgeno nuotrauka', 25, 25],
                ['Įrašymas į laikmeną', 5, 5],
                ['Nuskausminimas', 10, 10],
                ['Vienkartinės medžiagos', 5, 15],
            ],
            'Periodontologinės paslaugos' => [
                ['Vieno danties kiuretažas', 30, 40],
                ['Vieno danties gingivektomija', 49, 49],
                ['Klinikinis vainiko prailginimas', 80, 100],
                ['Surišimas stiklo pluošto juostele (vienas dantis)', 40, 40],
                ['Recesijos dengimas', 250, 250],
                ['Fiksuotų audinių sukūrimas', 250, 250],
                ['Periimplantito gydymas', 200, 200],
            ],
            'Burnos higiena ir balinimas' => [
                ['Profesionali burnos higiena', 60, 70],
                ['Profesionali burnos higiena su optika (giluminė)', 70, 80],
                ['Kabinetinis balinimas (BEYOND sistema)', 224, 224],
                ['Balinimas kapomis (1 kapa)', 70, 70],
                ['Atspaudas kapai', 20, 20],
            ],
        ];
    }

    public function run(): void
    {
        $position = 0;
        $categoryPosition = 0;

        foreach (self::catalog() as $category => $items) {
            $categoryPosition++;

            foreach ($items as [$name, $from, $to]) {
                $position++;

                PriceItem::query()->updateOrCreate(
                    ['category' => $category, 'name' => $name],
                    [
                        'price_from' => $from,
                        'price_to' => $to,
                        'default_price' => $from,
                        'category_position' => $categoryPosition,
                        'position' => $position,
                    ],
                );
            }
        }
    }
}
