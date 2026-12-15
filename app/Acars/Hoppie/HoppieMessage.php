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

    public function isLogonRequest(): bool
    {
        return $this->matches('/\bLOGON\b/i');
    }

    public function isClearanceRequest(): bool
    {
        return ! $this->isLogonRequest() &&
            $this->matches('/\b(PREDEP|PDC|DCL)\b|\bREQ(UEST)?\b.*\b(CLEARANCE|CLR)\b/i');
    }

    public function isAcknowledgement(): bool
    {
        return $this->matches('/\b(WILCO|ROGER|RGR|ACCEPT)\b/i');
    }

    private function matches(string $pattern): bool
    {
        return ($this->isTelex() || $this->isCpdlc()) && preg_match($pattern, $this->text()) === 1;
    }
}
