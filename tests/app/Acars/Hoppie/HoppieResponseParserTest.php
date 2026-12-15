<?php

namespace App\Acars\Hoppie;

use App\BaseUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class HoppieResponseParserTest extends BaseUnitTestCase
{
    private HoppieResponseParser $parser;

    public function setUp(): void
    {
        parent::setUp();
        $this->parser = new HoppieResponseParser;
    }

    public static function successProvider(): array
    {
        return [
            'bare ok' => ['ok', true],
            'ok with payload' => ['ok {BAW123}', true],
            'ok no space' => ['ok{BAW123}', true],
            'ok with whitespace' => ["  ok {}\n", true],
            'upper case ok' => ['OK {}', true],
            'error' => ['error {callsign already in use}', false],
            'empty' => ['', false],
            'not ok' => ['notok {}', false],
            'garbage' => ['<html>', false],
        ];
    }

    #[DataProvider('successProvider')]
    public function testItDeterminesSuccess(string $body, bool $expected)
    {
        $this->assertSame($expected, $this->parser->isSuccessful($body));
    }

    public static function payloadProvider(): array
    {
        return [
            'bare ok' => ['ok', ''],
            'empty group' => ['ok {}', ''],
            'online callsigns' => ['ok {BAW123 BAW456}', 'BAW123 BAW456'],
            'error reason' => ['error {callsign already in use}', 'callsign already in use'],
            'unterminated' => ['ok {BAW123', ''],
        ];
    }

    #[DataProvider('payloadProvider')]
    public function testItReturnsPayload(string $body, string $expected)
    {
        $this->assertSame($expected, $this->parser->payload($body));
    }

    public function testItReturnsNoMessagesForEmptyPoll()
    {
        $this->assertEmpty($this->parser->messages('ok'));
        $this->assertEmpty($this->parser->messages('ok {}'));
    }

    public function testItReturnsNoMessagesForErrorResponse()
    {
        $this->assertEmpty($this->parser->messages('error {BAW123 telex {HELLO}}'));
    }

    public function testItParsesASingleTelex()
    {
        $messages = $this->parser->messages('ok {BAW123 telex {REQUEST PREDEP CLEARANCE BAW123 A320 TO KJFK AT EGLL STAND 512 ATIS A}}');

        $this->assertCount(1, $messages);
        $this->assertEquals(
            new HoppieMessage('BAW123', 'telex', 'REQUEST PREDEP CLEARANCE BAW123 A320 TO KJFK AT EGLL STAND 512 ATIS A'),
            $messages->first()
        );
        $this->assertTrue($messages->first()->isTelex());
        $this->assertNull($messages->first()->cpdlcPacket());
    }

    public function testItParsesMultipleMessages()
    {
        $messages = $this->parser->messages(
            'ok {BAW123 telex {HELLO}} {EZY45 cpdlc {/data2/3/12/N/WILCO}} {RYR1 progress {OUT 1200}}'
        );

        $this->assertEquals(
            [
                new HoppieMessage('BAW123', 'telex', 'HELLO'),
                new HoppieMessage('EZY45', 'cpdlc', '/data2/3/12/N/WILCO'),
                new HoppieMessage('RYR1', 'progress', 'OUT 1200'),
            ],
            $messages->all()
        );
        $this->assertEquals(
            new CpdlcPacket(3, 12, CpdlcResponseType::No, 'WILCO'),
            $messages[1]->cpdlcPacket()
        );
    }

    public function testItNormalisesCallsignAndType()
    {
        $this->assertEquals(
            new HoppieMessage('BAW123', 'cpdlc', '/data2/1//Y/REQUEST LOGON'),
            $this->parser->messages('ok {baw123 CPDLC {/data2/1//Y/REQUEST LOGON}}')->first()
        );
    }

    public function testItKeepsNestedBracesInPacket()
    {
        $this->assertEquals(
            new HoppieMessage('BAW123', 'telex', 'A {B} C'),
            $this->parser->messages('ok {BAW123 telex {A {B} C}}')->first()
        );
    }

    public function testItHandlesMessagesWithEmptyPacket()
    {
        $this->assertEquals(
            new HoppieMessage('BAW123', 'telex', ''),
            $this->parser->messages('ok {BAW123 telex {}}')->first()
        );
    }

    public function testItHandlesPacketWithoutBraces()
    {
        $this->assertEquals(
            new HoppieMessage('BAW123', 'telex', 'HELLO THERE'),
            $this->parser->messages('ok {BAW123 telex HELLO THERE}')->first()
        );
    }

    public function testItSkipsMalformedGroups()
    {
        $messages = $this->parser->messages('ok {JUNK} {BAW123 telex {HELLO}} {EZY45 telex {UNTERMINATED}');

        $this->assertEquals([new HoppieMessage('BAW123', 'telex', 'HELLO')], $messages->all());
    }
}
