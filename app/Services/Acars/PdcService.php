<?php

namespace App\Services\Acars;

use App\Acars\Exception\AcarsRequestException;
use App\Acars\Hoppie\CpdlcPacket;
use App\Acars\Hoppie\CpdlcResponseType;
use App\Acars\Hoppie\HoppieClient;
use App\Acars\Hoppie\HoppieMessage;
use App\Acars\Pdc\PdcStatus;
use App\Events\Acars\PdcClosedEvent;
use App\Events\Acars\PdcRequestedEvent;
use App\Events\Acars\PdcUpdatedEvent;
use App\Exceptions\Acars\PdcActionNotAllowedException;
use App\Exceptions\Acars\PdcInvalidStatusException;
use App\Models\Acars\AcarsStation;
use App\Models\Acars\PdcRequest;
use App\Models\Vatsim\NetworkControllerPosition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PdcService
{
    public const EXPIRE_AFTER_MINUTES = 30;

    public function __construct(private readonly HoppieClient $client) {}

    public function openRequests(): Collection
    {
        return PdcRequest::open()->with('station')->orderBy('id')->get();
    }

    public function handleMessage(AcarsStation $station, HoppieMessage $message): void
    {
        if ($message->isLogonRequest()) {
            $this->send($station, $message->from, 'UNABLE', CpdlcResponseType::NotRequired);
        } elseif ($message->isClearanceRequest()) {
            $this->receiveRequest($station, $message);
        } elseif ($message->isAcknowledgement()) {
            $this->receiveAcknowledgement($station, $message);
        }
    }

    /**
     * @throws PdcActionNotAllowedException|PdcInvalidStatusException|AcarsRequestException
     */
    public function sendClearance(PdcRequest $request, int $userId, array $clearance): void
    {
        $this->assertCanAct($request, $userId, PdcStatus::pending());

        $text = $this->formatClearance($request->callsign, $clearance);
        $messageId = $this->send($request->station, $request->callsign, $text, CpdlcResponseType::Roger);

        $this->update($request, [
            'status' => PdcStatus::ClearanceSent,
            'clearance' => $text,
            'clearance_message_id' => $messageId,
            'user_id' => $userId,
        ]);
        Log::info(sprintf('PDC clearance sent to %s by %d', $this->describe($request), $userId));
    }

    /**
     * @throws PdcActionNotAllowedException|PdcInvalidStatusException|AcarsRequestException
     */
    public function standby(PdcRequest $request, int $userId): void
    {
        $this->assertCanAct($request, $userId, [PdcStatus::Requested]);
        $this->send($request->station, $request->callsign, 'STANDBY', CpdlcResponseType::NotRequired);
        $this->update($request, ['status' => PdcStatus::Standby, 'user_id' => $userId]);
        Log::info(sprintf('PDC standby sent to %s by %d', $this->describe($request), $userId));
    }

    /**
     * @throws PdcActionNotAllowedException|PdcInvalidStatusException|AcarsRequestException
     */
    public function revertToVoice(PdcRequest $request, int $userId): void
    {
        $this->assertCanAct($request, $userId, PdcStatus::pending());
        $this->send($request->station, $request->callsign, 'UNABLE - CALL ON FREQ', CpdlcResponseType::Roger);
        $this->update($request, ['status' => PdcStatus::Voice, 'user_id' => $userId]);
        Log::info(sprintf('PDC for %s reverted to voice by %d', $this->describe($request), $userId));
    }

    /**
     * Tells every pilot still waiting on the station that ATC has gone, then closes all its requests.
     *
     * @param  Collection<HoppieMessage>  $finalMessages
     */
    public function closeStation(AcarsStation $station, Collection $finalMessages): void
    {
        $requests = PdcRequest::open()->where('acars_station_id', $station->id)->get();

        $requests->filter(fn (PdcRequest $request) => $request->isPending())
            ->pluck('callsign')
            ->merge(
                $finalMessages->filter(fn (HoppieMessage $message) => $message->isClearanceRequest())->pluck('from')
            )
            ->unique()
            ->each(fn (string $callsign) => $this->trySend(
                $station,
                $callsign,
                sprintf('%s ATC OFFLINE - PDC REQUEST CANCELLED - CONTACT ATC BY VOICE', $station->callsign)
            ));

        $requests->each(fn (PdcRequest $request) => $this->expire($request));
    }

    public function expireStaleRequests(): void
    {
        PdcRequest::open()
            ->where('updated_at', '<', now()->subMinutes(self::EXPIRE_AFTER_MINUTES))
            ->get()
            ->each(fn (PdcRequest $request) => $this->expire($request));
    }

    /**
     * Only the controller providing delivery at the airfield (first online in its top-down) may act.
     */
    public function canAct(PdcRequest $request, int $userId): bool
    {
        $userPositionId = NetworkControllerPosition::where('cid', $userId)->value('controller_position_id');

        $deliveryPositionId = DB::table('top_downs')
            ->join(
                'network_controller_positions',
                'network_controller_positions.controller_position_id',
                '=',
                'top_downs.controller_position_id'
            )
            ->where('top_downs.airfield_id', $request->station->airfield_id)
            ->orderBy('top_downs.order')
            ->value('top_downs.controller_position_id');

        return $userPositionId !== null && (int) $userPositionId === (int) $deliveryPositionId;
    }

    private function receiveRequest(AcarsStation $station, HoppieMessage $message): void
    {
        $attributes = [
            'status' => PdcStatus::Requested,
            'request_text' => $message->text(),
            'clearance' => null,
            'clearance_message_id' => null,
            'user_id' => null,
        ];

        $request = $this->findOpen($station, $message->from);
        $request
            ? $request->update($attributes)
            : $request = PdcRequest::create([...$attributes, 'acars_station_id' => $station->id, 'callsign' => $message->from]);

        event(new PdcRequestedEvent($request));
        Log::info(sprintf('PDC request received from %s', $this->describe($request)));

        $this->trySend(
            $station,
            $message->from,
            sprintf('DEPART MESSAGE REQUEST RECEIVED %s REQUEST BEING PROCESSED', $this->timestamp())
        );
    }

    private function receiveAcknowledgement(AcarsStation $station, HoppieMessage $message): void
    {
        $request = $this->findOpen($station, $message->from);
        $replyTo = $message->cpdlcPacket()?->replyToMessageId;
        if (
            $request?->status !== PdcStatus::ClearanceSent ||
            ($replyTo !== null && $replyTo !== $request->clearance_message_id)
        ) {
            Log::debug(sprintf(
                'Ignoring PDC acknowledgement from %s at %s: status %s, reply to %s',
                $message->from,
                $station->callsign,
                $request?->status->value ?? 'none',
                $replyTo ?? 'none'
            ));

            return;
        }

        $this->update($request, ['status' => PdcStatus::Acknowledged]);
        Log::info(sprintf('PDC for %s acknowledged', $this->describe($request)));
        $this->trySend(
            $station,
            $message->from,
            sprintf('DEPART MESSAGE ACK RECEIVED %s CLEARANCE CONFIRMED', $this->timestamp())
        );
    }

    private function assertCanAct(PdcRequest $request, int $userId, array $allowedStatuses): void
    {
        if (! $this->canAct($request, $userId)) {
            Log::warning(sprintf(
                'User %d tried to act on PDC for %s but is not providing delivery',
                $userId,
                $this->describe($request)
            ));
            throw new PdcActionNotAllowedException('You must be providing delivery at this airfield');
        }

        if (! in_array($request->status, $allowedStatuses, true)) {
            throw new PdcInvalidStatusException(sprintf('PDC request is %s', $request->status->value));
        }
    }

    // Pilot clients render @ as line breaks, so each value sits on its own line (as vSMR)
    private function formatClearance(string $callsign, array $clearance): string
    {
        $value = fn (string $value) => '@'.$value.'@';

        return strtoupper(implode(' ', array_filter([
            $value($callsign),
            'CLRD TO', $value($clearance['destination']),
            'OFF', $value($clearance['runway']),
            isset($clearance['sid']) ? 'VIA '.$value($clearance['sid']) : null,
            'INIT CLB', $value($clearance['initial_altitude']),
            'SQUAWK', $value($clearance['squawk']),
            'NEXT FREQ', $value($clearance['frequency']),
            $clearance['remarks'] ?? null,
        ])));
    }

    private function findOpen(AcarsStation $station, string $callsign): ?PdcRequest
    {
        return PdcRequest::open()
            ->where('acars_station_id', $station->id)
            ->where('callsign', $callsign)
            ->latest('id')
            ->first();
    }

    private function update(PdcRequest $request, array $attributes): void
    {
        $request->update($attributes);
        event(new PdcUpdatedEvent($request));
    }

    private function expire(PdcRequest $request): void
    {
        $request->update(['status' => PdcStatus::Expired]);
        event(new PdcClosedEvent($request));
        Log::info(sprintf('PDC for %s expired', $this->describe($request)));
    }

    private function describe(PdcRequest $request): string
    {
        return sprintf('%s at %s', $request->callsign, $request->station->callsign);
    }

    private function send(
        AcarsStation $station,
        string $to,
        string $text,
        CpdlcResponseType $responseType
    ): int {
        // Reply reference left empty, as vSMR does
        $packet = new CpdlcPacket($station->nextMessageId(), null, $responseType, $text);
        $this->client->send($station->callsign, $to, 'cpdlc', $packet->toString());

        return $packet->messageId;
    }

    private function trySend(AcarsStation $station, string $to, string $text): void
    {
        try {
            $this->send($station, $to, $text, CpdlcResponseType::NotRequired);
        } catch (AcarsRequestException) {
            // Already logged by the client
        }
    }

    private function timestamp(): string
    {
        return now()->format('Hi\Z dmy');
    }
}
