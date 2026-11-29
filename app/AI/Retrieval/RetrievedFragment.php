<?php

declare(strict_types=1);

namespace App\AI\Retrieval;

/** Fragmento recuperado con su procedencia completa (fuente, versión, criterio). */
final class RetrievedFragment
{
    /** @param string[] $matchedTerms */
    public function __construct(
        public string $refId,
        public ?int $chunkId,
        public ?int $sourceId,
        public ?int $criterionId,
        public string $label,
        public ?string $sourceVersion,
        public string $content,
        public float $score,
        public array $matchedTerms,
        public array $details = []
    ) {
    }

    public function toPromptArray(): array
    {
        return [
            'reference_id' => $this->refId,
            'label' => $this->label,
            'criterion_id' => $this->criterionId,
            'version' => $this->sourceVersion,
            'fragment' => $this->content,
        ];
    }
}
