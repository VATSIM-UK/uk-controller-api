<?php

namespace App\Acars\Hoppie;

class HoppieMessage
{
    public function __construct(
        public readonly string $from,
        public readonly string $type,
        public readonly string $packet
    ) {}

    public function isTelex(): bool
    {
        return $this->type === 'telex';
    }

    public function isCpdlc(): bool
    {
        return $this->type === 'cpdlc';
    }

    public function cpdlcPacket(): ?CpdlcPacket
    {
        return $this->isCpdlc() ? CpdlcPacket::parse($this->packet) : null;
    }

    public function text(): string
    {
        return $this->cpdlcPacket()?->text ?? $this->packet;
    }

    public function isClearanceRequest(): bool
    {
        return ($this->isTelex() || $this->isCpdlc()) &&
            ! preg_match('/\bLOGON\b/i', $this->text()) &&
            preg_match('/\b(PREDEP|PDC|DCL)\b|\bREQ(UEST)?\b.*\b(CLEARANCE|CLR)\b/i', $this->text()) === 1;
    }
}
