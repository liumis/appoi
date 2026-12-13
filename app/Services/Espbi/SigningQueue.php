<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Pasirašymo eilė mūsų pusėje. ESPBI bendro dokumentų paketo neturi.
 * Kitas dokumentas pradedamas tik po sėkmingo ankstesnio patvirtinimo.
 * Būsena saugoma pas kvietėją per toArray() ir atkuriama per fromArray().
 */
class SigningQueue
{
    /**
     * @param  list<string>  $compositionIds
     */
    public function __construct(
        private array $compositionIds = [],
        private int $index = 0,
        private string $transactionId = '',
        private string $currentId = '',
    ) {}

    public function add(string $compositionId): void
    {
        if (preg_match('/^\d+$/', $compositionId)) {
            $this->compositionIds[] = $compositionId;
        }
    }

    /**
     * @return list<string>
     */
    public function pending(): array
    {
        return array_values(array_slice($this->compositionIds, $this->index));
    }

    /**
     * @return array{url: string, transactionId: string, compositionId: string}
     */
    public function startNext(DocumentSigner $signer, string $requestorId, string $personalCode, string $returnUrl): array
    {
        $compositionId = $this->compositionIds[$this->index] ?? '';
        if ($compositionId === '') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Pasirašymo eilė tuščia.');
        }
        $started = $signer->start($compositionId, $requestorId, $personalCode, $returnUrl);
        $this->currentId = $compositionId;
        $this->transactionId = $started['transactionId'];

        return $started + ['compositionId' => $compositionId];
    }

    /**
     * Patvirtina einamą transakciją. Pavykus pereina prie kito numerio.
     */
    public function confirmCurrent(DocumentSigner $signer, string $requestorId): EspbiResponse
    {
        $confirmed = $signer->confirm($this->transactionId, $requestorId);
        if ($confirmed->successful(200, 201, 204)) {
            $this->index++;
            $this->transactionId = '';
            $this->currentId = '';
        }

        return $confirmed;
    }

    public function currentId(): string
    {
        return $this->currentId;
    }

    /**
     * @return array{compositionIds: list<string>, index: int, transactionId: string, currentId: string}
     */
    public function toArray(): array
    {
        return [
            'compositionIds' => $this->compositionIds,
            'index' => $this->index,
            'transactionId' => $this->transactionId,
            'currentId' => $this->currentId,
        ];
    }

    /**
     * @param  array{compositionIds?: list<string>, index?: int, transactionId?: string, currentId?: string}  $state
     */
    public static function fromArray(array $state): self
    {
        return new self(
            array_values(array_map('strval', $state['compositionIds'] ?? [])),
            (int) ($state['index'] ?? 0),
            (string) ($state['transactionId'] ?? ''),
            (string) ($state['currentId'] ?? ''),
        );
    }
}
