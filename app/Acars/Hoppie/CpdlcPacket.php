<?php

namespace App\Acars\Hoppie;

// Format: /data2/<message id>/<reply to id, optional>/<response type>/<text>
class CpdlcPacket
{
    private const PREFIX = 'data2';

    public function __construct(
        public readonly int $messageId,
        public readonly ?int $replyToMessageId,
        public readonly CpdlcResponseType $responseType,
        public readonly string $text
    ) {}

    public static function parse(string $packet): ?self
    {
        $parts = explode('/', trim($packet), 6);
        if (count($parts) !== 6 || $parts[0] !== '' || strtolower($parts[1]) !== self::PREFIX) {
            return null;
        }

        [, , $messageId, $replyToMessageId, $responseType, $text] = $parts;
        $responseType = CpdlcResponseType::tryFrom(strtoupper($responseType));
        if (! ctype_digit($messageId) || ($replyToMessageId !== '' && ! ctype_digit($replyToMessageId)) || ! $responseType) {
            return null;
        }

        return new self(
            (int) $messageId,
            $replyToMessageId === '' ? null : (int) $replyToMessageId,
            $responseType,
            trim($text)
        );
    }

    public function toString(): string
    {
        return sprintf(
            '/%s/%d/%s/%s/%s',
            self::PREFIX,
            $this->messageId,
            $this->replyToMessageId ?? '',
            $this->responseType->value,
            $this->text
        );
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
