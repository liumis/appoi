<?php

namespace App\Services\Espbi;

use App\Models\Log;
use App\Models\User;
use App\Models\Visit;
use App\Services\ActivityLogger;
use RuntimeException;
use Throwable;

class SignVisitDocuments
{
    public const SESSION_KEY = 'espbi_signing';

    public function __construct(
        private readonly VisitDocument $visits,
        private readonly ReferralDocument $referrals,
        private readonly PrescriptionDocument $prescriptions,
        private readonly DocumentSigner $signer,
    ) {}

    /**
     * Sukuria pažymėtus dokumentus ir grąžina pirmo pasirašymo adresą.
     * Tekstas lieka, kol pasirašymas patvirtinamas.
     *
     * @param  list<string>  $keys
     * @param  list<array{visit_id: int, documents: list<string>}>  $pending
     */
    public function begin(Visit $visit, array $keys, array $pending = [], string $personalCode = ''): string
    {
        $visit->refresh();

        if (! $visit->doctorUsesEspbi()) {
            throw new RuntimeException('Šiam gydytojui ESPBI išjungta.');
        }

        $documents = array_values(array_intersect(array_keys(EspbiDocuments::options($visit)), $keys));

        if ($documents === []) {
            throw new RuntimeException('Pažymėkite dokumentus, kuriuos norite pasirašyti.');
        }

        app(EspbiLogContext::class)->forVisit($visit, $documents);
        $context = [
            'visit_id' => $visit->id,
            'documents' => $documents,
        ];

        try {
            [$personalCode, $requestorId] = $this->identity($visit, $personalCode);

            if ($visit->arrival_prepared_at !== null && $visit->espbi_arrived_at === null) {
                app(CreateVisitArrival::class)->create($visit, CreateVisitArrival::choices($visit), $personalCode);
                $visit->refresh();
            }

            $items = [];

            if (array_intersect($documents, EspbiDocuments::PACKAGE) !== []) {
                $items[] = $this->package($visit, $personalCode, $requestorId);
            }

            if (in_array('referral', $documents, true)) {
                $items[] = $this->referral($visit, $personalCode, $requestorId);
            }

            if (in_array('prescription', $documents, true)) {
                $items[] = $this->prescription($visit, $personalCode, $requestorId);
            }

            $queue = new SigningQueue;
            foreach ($items as $item) {
                $queue->add($item['id']);
            }

            $started = $queue->startNext(
                $this->signer,
                $requestorId,
                '',
                route('espbi.sign.return', ['visit' => $visit->id]),
            );

            session([
                self::SESSION_KEY => [
                    'visit_id' => $visit->id,
                    'items' => $items,
                    'queue' => $queue->toArray(),
                    'pending' => array_values($pending),
                    'personal_code' => $personalCode,
                ],
            ]);

            $this->log(Log::ACTION_ESVEIKATA_DOCUMENT_SIGN, true, $context + [
                'phase' => 'started',
                'espbi_id' => $started['compositionId'],
            ]);

            return $started['url'];
        } catch (Throwable $exception) {
            $this->log(Log::ACTION_ESVEIKATA_DOCUMENT_SIGN, false, $context + [
                'phase' => 'started',
                'error' => $this->errorText($exception),
            ]);

            throw $exception;
        }
    }

    /**
     * Patvirtina einamą pasirašymą, ištrina to dokumento tekstą ir palieka datą bei ESPBI numerį.
     * Jei eilėje yra kitas dokumentas, grąžina jo pasirašymo adresą.
     */
    public function complete(Visit $visit): ?string
    {
        if (! $visit->doctorUsesEspbi()) {
            throw new RuntimeException('Šiam gydytojui ESPBI išjungta.');
        }

        $state = session(self::SESSION_KEY);

        if (! is_array($state) || (int) ($state['visit_id'] ?? 0) !== $visit->id) {
            throw new RuntimeException('Pasirašymo eilės nėra.');
        }

        $queue = SigningQueue::fromArray($state['queue']);
        $currentId = $queue->currentId();
        $documents = $this->documentsFor($state['items'] ?? [], $currentId);
        app(EspbiLogContext::class)->forVisit($visit, $documents);
        $context = [
            'visit_id' => $visit->id,
            'documents' => $documents,
            'espbi_id' => $currentId,
        ];

        try {
            $visit->loadMissing('doctor');
            $requestorId = trim((string) $visit->doctor?->espbi_practitioner_id);

            if (! preg_match('/^\d+$/', $requestorId)) {
                throw new RuntimeException('Gydytojas neturi ESPBI specialisto numerio.');
            }

            $confirmed = $queue->confirmCurrent($this->signer, $requestorId);

            if (! $confirmed->successful(200, 201, 204)) {
                throw new RuntimeException('Pasirašymo patvirtinti nepavyko. HTTP '.$confirmed->code.'.');
            }

            $this->wipe($visit, $documents, $currentId);
            $this->log(Log::ACTION_ESVEIKATA_DOCUMENT_SIGN, true, $context + ['phase' => 'signed']);

            $personalCode = $this->queuedCode($state);

            if ($queue->pending() === []) {
                return $this->startPending(is_array($state['pending'] ?? null) ? $state['pending'] : [], $personalCode);
            }

            $started = $queue->startNext(
                $this->signer,
                $requestorId,
                '',
                route('espbi.sign.return', ['visit' => $visit->id]),
            );

            session([
                self::SESSION_KEY => [
                    'visit_id' => $visit->id,
                    'items' => $state['items'],
                    'queue' => $queue->toArray(),
                    'pending' => $state['pending'] ?? [],
                    'personal_code' => $personalCode,
                ],
            ]);

            return $started['url'];
        } catch (Throwable $exception) {
            $this->log(Log::ACTION_ESVEIKATA_DOCUMENT_SIGN, false, $context + [
                'phase' => 'signed',
                'error' => $this->errorText($exception),
            ]);

            throw $exception;
        }
    }

    /**
     * @param  list<mixed>  $pending
     */
    private function startPending(array $pending, string $personalCode): ?string
    {
        $next = array_shift($pending);

        if (! is_array($next)) {
            session()->forget(self::SESSION_KEY);

            return null;
        }

        $visit = Visit::query()->find((int) ($next['visit_id'] ?? 0));
        $documents = array_values(array_filter(
            is_array($next['documents'] ?? null) ? $next['documents'] : [],
            fn (mixed $document): bool => is_string($document) && array_key_exists($document, EspbiDocuments::LABELS),
        ));

        if (! $visit instanceof Visit || $documents === []) {
            return $this->startPending($pending, $personalCode);
        }

        return $this->begin($visit, $documents, $pending, $personalCode);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function queuedCode(array $state): string
    {
        $code = preg_replace('/\D+/', '', (string) ($state['personal_code'] ?? '')) ?? '';

        return preg_match('/^\d{11}$/', $code) === 1 ? $code : '';
    }

    /**
     * @return array{id: string, documents: list<string>}
     */
    private function package(Visit $visit, string $personalCode, string $requestorId): array
    {
        $existing = $this->pendingId($visit, 'e025');

        if ($existing !== null) {
            return ['id' => $existing, 'documents' => EspbiDocuments::PACKAGE];
        }

        $response = $this->visits->create(
            $personalCode,
            $requestorId,
            [
                'complaint' => $this->packageText($visit, 'complaint'),
                'anamnesis' => $this->packageText($visit, 'anamnesis'),
                'objective' => $this->packageText($visit, 'objective'),
                'plan' => (string) $visit->e025_plan,
                'tests' => (string) $visit->e025_tests,
                'treatment' => $this->packageText($visit, 'treatment'),
                'recommendations' => $this->packageText($visit, 'recommendations'),
                'remarks' => (string) $visit->e025_remarks,
            ],
            [
                'code' => (string) $visit->diagnosis_code,
                'type' => (string) $visit->diagnosis_type,
                'status' => (string) $visit->diagnosis_status,
                'verification' => (string) ($visit->diagnosis_verification ?: 'confirmed'),
                'severity' => (string) $visit->diagnosis_severity,
                'date' => $visit->diagnosis_date?->format('Y-m-d') ?? '',
                'notes' => (string) $visit->diagnosis_notes,
                'circumstances' => (string) $visit->diagnosis_circumstances,
            ],
        );

        return $this->storeCreated($visit, $response, EspbiDocuments::PACKAGE);
    }

    private function packageText(Visit $visit, string $field): string
    {
        $fromDescription = trim((string) $visit->getAttribute('e025_'.$field));

        if ($fromDescription !== '') {
            return $fromDescription;
        }

        return trim((string) $visit->getAttribute('diagnosis_'.$field));
    }

    /**
     * @return array{id: string, documents: list<string>}
     */
    private function referral(Visit $visit, string $personalCode, string $requestorId): array
    {
        $existing = $this->pendingId($visit, 'referral');

        if ($existing !== null) {
            return ['id' => $existing, 'documents' => ['referral']];
        }

        $response = $this->referrals->create(
            $personalCode,
            $requestorId,
            [
                'complaint' => (string) $visit->referral_complaint,
                'anamnesis' => (string) $visit->referral_anamnesis,
                'objective' => (string) $visit->referral_objective,
                'treatment' => (string) $visit->referral_treatment,
            ],
            (string) $visit->referral_type,
            (string) $visit->referral_note,
            (string) ($visit->diagnosis_type ?: 'primary'),
        );

        return $this->storeCreated($visit, $response, ['referral']);
    }

    /**
     * @return array{id: string, documents: list<string>}
     */
    private function prescription(Visit $visit, string $personalCode, string $requestorId): array
    {
        $existing = $this->pendingId($visit, 'prescription');

        if ($existing !== null) {
            return ['id' => $existing, 'documents' => ['prescription']];
        }

        $response = $this->prescriptions->create(
            $personalCode,
            $requestorId,
            (string) $visit->prescription_type,
            app(SignedDiagnosisCode::class)->forPrescription($visit),
            [
                'name' => (string) $visit->prescription_name,
                'medicationId' => (string) $visit->prescription_product_id,
                'dosage' => (string) $visit->prescription_dosage,
                'activeSubstance' => (string) $visit->prescription_substance,
                'strength' => (string) $visit->prescription_strength,
                'form' => (string) $visit->prescription_form,
                'making' => (string) $visit->prescription_making,
            ],
        );

        return $this->storeCreated($visit, $response, ['prescription']);
    }

    /**
     * @param  list<string>  $documents
     * @return array{id: string, documents: list<string>}
     */
    private function storeCreated(Visit $visit, EspbiResponse $response, array $documents): array
    {
        $identifier = $response->compositionId();

        if (! $response->successful(200, 201) || $identifier === '') {
            throw new EspbiException($response, 'Dokumento sukurti nepavyko. '.$response->failureText());
        }

        foreach ($documents as $document) {
            $visit->setAttribute($document.'_espbi_id', $identifier);
        }

        $visit->save();

        $this->log(Log::ACTION_ESVEIKATA_DOCUMENT_SEND, true, [
            'visit_id' => $visit->id,
            'documents' => $documents,
            'espbi_id' => $identifier,
        ]);

        return ['id' => $identifier, 'documents' => $documents];
    }

    /**
     * @param  list<string>  $documents
     */
    private function wipe(Visit $visit, array $documents, string $identifier): void
    {
        $values = [];

        foreach ($documents as $document) {
            foreach (EspbiDocuments::columns($document) as $column) {
                $values[$column] = null;
            }

            $values[$document.'_espbi_id'] = $identifier;
            $values[$document.'_signed_at'] = now();
        }

        $visit->forceFill($values)->save();
    }

    private function pendingId(Visit $visit, string $document): ?string
    {
        $identifier = trim((string) $visit->getAttribute($document.'_espbi_id'));

        if ($identifier !== '' && ! EspbiDocuments::isSigned($visit, $document)) {
            return $identifier;
        }

        return null;
    }

    /**
     * @param  list<array{id?: string, documents?: list<string>}>  $items
     * @return list<string>
     */
    private function documentsFor(array $items, string $identifier): array
    {
        foreach ($items as $item) {
            if ((string) ($item['id'] ?? '') === $identifier) {
                return array_values($item['documents'] ?? []);
            }
        }

        return [];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function identity(Visit $visit, string $personalCode): array
    {
        $visit->loadMissing('doctor');
        $digits = preg_replace('/\D+/', '', $personalCode) ?? '';
        $personalCode = preg_match('/^\d{11}$/', $digits) === 1 ? $digits : '';
        $requestorId = trim((string) $visit->doctor?->espbi_practitioner_id);
        $missing = [];

        if ($personalCode === '') {
            $missing[] = 'Įveskite asmens kodą.';
        }

        if (! preg_match('/^\d+$/', $requestorId)) {
            $missing[] = 'Gydytojas neturi ESPBI specialisto numerio.';
        }

        if ($missing !== []) {
            throw new RuntimeException(implode(' ', $missing));
        }

        return [$personalCode, $requestorId];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $action, bool $success, array $context): void
    {
        $user = auth()->user();

        ActivityLogger::record(
            action: $action,
            success: $success,
            username: $user instanceof User ? $user->email : null,
            userId: $user?->getAuthIdentifier(),
            context: app(EspbiLogContext::class)->merge($context),
        );
    }

    private function errorText(Throwable $exception): string
    {
        if ($exception instanceof EspbiException && $exception->response->code > 0) {
            return 'ESPBI užklausa nepavyko. HTTP '.$exception->response->code.'.';
        }

        return $exception->getMessage();
    }
}
