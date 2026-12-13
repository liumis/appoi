<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * PUB integracijos įėjimas.
 *
 * $espbi = Espbi::pub();
 * $espbi->catalog()->referralTypes();
 * $espbi->catalog()->prescriptionTypes();
 * $espbi->diagnoses()->list($asmensKodas, $requestorId);
 *
 * Rašymo metodai kuria įrašus PUB aplinkoje. Pasirašymo eilė saugoma pas kvietėją.
 */
class Espbi
{
    public function __construct(private readonly EspbiClient $client)
    {
    }

    public static function pub(): self
    {
        return new self(EspbiClient::pub());
    }

    public function client(): EspbiClient
    {
        return $this->client;
    }

    public function catalog(): EspbiCatalog
    {
        return new EspbiCatalog();
    }

    public function patients(): PatientDirectory
    {
        return new PatientDirectory($this->client);
    }

    public function practitioners(): PractitionerDirectory
    {
        return new PractitionerDirectory($this->client);
    }

    public function arrivals(): ArrivalService
    {
        return new ArrivalService($this->client, new ContextFactory($this->client));
    }

    public function diagnoses(): DiagnosisService
    {
        $context = new ContextFactory($this->client);
        $catalog = new EspbiCatalog();

        return new DiagnosisService(
            $this->client,
            new PatientDirectory($this->client),
            new VisitDocument($this->client, $context, $catalog),
        );
    }

    public function visits(): VisitDocument
    {
        return new VisitDocument($this->client, new ContextFactory($this->client), new EspbiCatalog());
    }

    public function referrals(): ReferralDocument
    {
        return new ReferralDocument($this->client, new ContextFactory($this->client), new EspbiCatalog());
    }

    public function prescriptions(): PrescriptionDocument
    {
        return new PrescriptionDocument($this->client, new ContextFactory($this->client), new EspbiCatalog());
    }

    public function signing(): DocumentSigner
    {
        return new DocumentSigner($this->client);
    }

    /**
     * @param list<string> $compositionIds
     */
    public function queue(array $compositionIds = []): SigningQueue
    {
        $queue = new SigningQueue();
        foreach ($compositionIds as $compositionId) {
            $queue->add($compositionId);
        }

        return $queue;
    }

    public function childCertificates(): ChildCertificateQuery
    {
        return new ChildCertificateQuery($this->client);
    }
}
