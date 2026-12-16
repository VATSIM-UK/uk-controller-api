<?php

namespace App\Acars\Hoppie;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Exception\CallsignInUseException;
use App\Models\Acars\AcarsMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

// https://www.hoppie.nl/acars/system/tech.html
class HoppieClient
{
    // As requested by Hoppie
    private const TIMEOUT_SECONDS = 15;

    private const SERVER = 'SERVER';

    private const CALLSIGN_IN_USE = 'callsign already in use';

    public function __construct(private readonly HoppieResponseParser $parser) {}

    /** @throws AcarsRequestException */
    public function send(string $from, string $to, string $type, string $packet): string
    {
        return $this->makeRequest($from, $to, $type, $packet);
    }

    /**
     * Also keeps the callsign locked to our logon code and shows it as online.
     *
     * @return Collection<int, HoppieMessage>
     *
     * @throws AcarsRequestException
     */
    public function poll(string $callsign): Collection
    {
        return $this->parser->messages($this->makeRequest($callsign, self::SERVER, 'poll', ''));
    }

    /**
     * Returns which of the space-separated callsigns in the packet are online (or all, for ALL-CALLSIGNS).
     *
     * @return Collection<int, string>
     *
     * @throws AcarsRequestException
     */
    public function ping(string $from, string $packet): Collection
    {
        $payload = trim($this->parser->payload($this->makeRequest($from, self::SERVER, 'ping', $packet)));

        return collect($payload === '' ? [] : preg_split('/\s+/', $payload));
    }

    /** @throws AcarsRequestException */
    private function makeRequest(string $from, string $to, string $type, string $packet): string
    {
        $message = [
            'logon' => config('acars.hoppie.login_code'),
            'type' => $type,
            'to' => $to,
            'from' => $from,
            'packet' => $packet,
        ];

        try {
            $response = Http::asForm()->timeout(self::TIMEOUT_SECONDS)->post(config('acars.hoppie.url'), $message);
            $body = $response->body();
            $successful = $response->successful() && $this->parser->isSuccessful($body);
        } catch (ConnectionException $exception) {
            $body = $exception->getMessage();
            $successful = false;
        }

        AcarsMessage::create(
            [
                'message' => http_build_query(array_diff_key($message, ['logon' => null])),
                'successful' => $successful,
            ]
        );

        if (! $successful) {
            $errorMessage = sprintf('Acars request failed, response: %s', $body);
            if (str_contains(strtolower($this->parser->payload($body)), self::CALLSIGN_IN_USE)) {
                throw new CallsignInUseException($errorMessage);
            }

            Log::error($errorMessage);
            throw new AcarsRequestException($errorMessage);
        }

        return $body;
    }
}
