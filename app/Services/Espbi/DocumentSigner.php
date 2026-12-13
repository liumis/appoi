<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Vieno dokumento pasirašymas per Registrų centro GoSign.
 * Viena užklausa pasirašo vieną Composition. Kelių dokumentų eilė yra SigningQueue.
 */
class DocumentSigner
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    /**
     * Grąžina GoSign adresą ir transakcijos numerį.
     * Tuščias asmens kodas leidžia jį įvesti pasirašymo lange.
     * Adresas kvietėjui nerodomas atsakyme kaip tekstas, jis naudojamas tik naršyklės peradresavimui.
     *
     * @return array{url: string, transactionId: string}
     */
    public function start(string $compositionId, string $requestorId, string $personalCode, string $returnUrl): array
    {
        if (!preg_match('/^\d+$/', $compositionId)) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Dokumento numeris netinka.');
        }
        if ($personalCode !== '' && !preg_match('/^\d{11}$/', $personalCode)) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Pasirašančio asmens kodas turi būti 11 skaitmenų arba tuščias.');
        }
        $query = 'id=' . rawurlencode($compositionId) . '&returnUrl=' . rawurlencode($returnUrl);
        if ($personalCode !== '') {
            $query .= '&personalCode=' . rawurlencode($personalCode);
        }
        $started = $this->client->get('/Documents/sign?' . $query, $requestorId);
        $parts = $this->parts($started);
        if (!in_array($started->code, [200, 302, 303], true) || $parts['url'] === '' || $parts['transactionId'] === '') {
            throw new EspbiException($started, 'Pasirašymo nuorodos gauti nepavyko. ' . $started->failureText());
        }

        return $parts;
    }

    /**
     * Patvirtina vieną jau pasirašytą transakciją. PDF kartu nesiunčiamas, nes pasirašė GoSign.
     */
    public function confirm(string $transactionId, string $requestorId): EspbiResponse
    {
        if ($transactionId === '') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Pasirašymo transakcijos nėra.');
        }

        return $this->client->post('/Documents/confirm?transaction=' . rawurlencode($transactionId), $requestorId, '');
    }

    /**
     * Parsisiunčia PDF be spaudo. Kvietėjas pats sprendžia, ar kūnas prasideda %PDF.
     */
    public function pdf(string $compositionId, string $requestorId): EspbiResponse
    {
        return $this->client->get('/Documents/' . rawurlencode($compositionId) . '/pdf?withSeal=0', $requestorId);
    }

    /**
     * PUB atsakyme transakcijos numeris būna kūne kabutėse, o GoSign adresas Location antraštėje.
     *
     * @return array{url: string, transactionId: string}
     */
    private function parts(EspbiResponse $response): array
    {
        $body = $response->body;
        $transaction = '';
        $url = '';
        if (preg_match('/^"([0-9]{4,})"$/', trim($body), $match)) {
            $transaction = $match[1];
        }
        if (preg_match('/^Location:\s*(https?:\/\/\S+)/mi', $response->headers, $match)) {
            $url = trim($match[1]);
            if ($transaction === '' && preg_match('#/(\d{4,})/#', $url, $id)) {
                $transaction = $id[1];
            }
        }

        return ['url' => $url, 'transactionId' => $transaction];
    }
}
