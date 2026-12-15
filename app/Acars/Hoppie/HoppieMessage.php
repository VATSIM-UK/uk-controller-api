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
}
