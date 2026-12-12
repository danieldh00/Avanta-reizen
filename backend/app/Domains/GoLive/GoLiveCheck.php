<?php

namespace App\Domains\GoLive;

/**
 * One line of the go-live check: what is checked, its state, an explanation (plain text, never personal data or
 * secrets) and where in the CRM it is arranged.
 */
final readonly class GoLiveCheck
{
    public function __construct(
        public string $label,
        public GoLiveState $state,
        public string $detail,
        public ?string $href = null,
    ) {}

    /**
     * A line that is ready or not, with its own explanation for both cases.
     */
    public static function when(bool $ready, string $label, string $readyText, string $openText, ?string $href = null, GoLiveState $notReady = GoLiveState::Open): self
    {
        return new self($label, $ready ? GoLiveState::Ready : $notReady, $ready ? $readyText : $openText, $href);
    }
}
