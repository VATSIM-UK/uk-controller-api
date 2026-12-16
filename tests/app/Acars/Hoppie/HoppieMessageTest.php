<?php

namespace App\Acars\Hoppie;

use App\BaseUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class HoppieMessageTest extends BaseUnitTestCase
{
    public function testItReturnsCpdlcText()
    {
        $this->assertSame('WILCO', (new HoppieMessage('BAW123', 'cpdlc', '/data2/2/1/N/WILCO'))->text());
    }

    public function testItReturnsTelexText()
    {
        $this->assertSame('HELLO', (new HoppieMessage('BAW123', 'telex', 'HELLO'))->text());
    }

    public static function clearanceRequestProvider(): array
    {
        return [
            'predep telex' => ['telex', 'REQUEST PREDEP CLEARANCE BAW123 A320 TO KJFK AT EGLL STAND 512 ATIS A', true],
            'pdc telex' => ['telex', 'PDC PLEASE', true],
            'dcl telex' => ['telex', 'DCL BAW123', true],
            'lower case' => ['telex', 'request predep clearance', true],
            'req clr' => ['telex', 'REQ CLR BAW123 TO KJFK', true],
            'clr without request' => ['telex', 'CLR RECEIVED', false],
            'weather request' => ['telex', 'REQUEST METAR EGLL', false],
            'cpdlc clearance request' => ['cpdlc', '/data2/7//Y/REQUEST DEPARTURE CLEARANCE', true],
            'cpdlc logon' => ['cpdlc', '/data2/1//Y/REQUEST LOGON', false],
            'clearance without request' => ['telex', 'CLEARANCE RECEIVED THANKS', false],
            'wilco' => ['cpdlc', '/data2/2/1/N/WILCO', false],
            'free text' => ['telex', 'HELLO', false],
            'pdc in word' => ['telex', 'PDCX', false],
            'progress' => ['progress', 'PDC', false],
        ];
    }

    #[DataProvider('clearanceRequestProvider')]
    public function testItIdentifiesClearanceRequests(string $type, string $packet, bool $expected)
    {
        $this->assertSame($expected, (new HoppieMessage('BAW123', $type, $packet))->isClearanceRequest());
    }

    public static function logonRequestProvider(): array
    {
        return [
            'cpdlc logon' => ['cpdlc', '/data2/1//Y/REQUEST LOGON', true],
            'telex logon' => ['telex', 'LOGON', true],
            'clearance request' => ['telex', 'REQUEST PREDEP CLEARANCE', false],
            'progress' => ['progress', 'LOGON', false],
        ];
    }

    #[DataProvider('logonRequestProvider')]
    public function testItIdentifiesLogonRequests(string $type, string $packet, bool $expected)
    {
        $this->assertSame($expected, (new HoppieMessage('BAW123', $type, $packet))->isLogonRequest());
    }

    public static function acknowledgementProvider(): array
    {
        return [
            'cpdlc wilco' => ['cpdlc', '/data2/2/1/N/WILCO', true],
            'cpdlc roger' => ['cpdlc', '/data2/2/1/N/ROGER', true],
            'telex rgr' => ['telex', 'RGR', true],
            'telex accept' => ['telex', 'ACCEPT', true],
            'unable' => ['cpdlc', '/data2/2/1/N/UNABLE', false],
            'in word' => ['telex', 'WILCOX', false],
            'progress' => ['progress', 'WILCO', false],
        ];
    }

    #[DataProvider('acknowledgementProvider')]
    public function testItIdentifiesAcknowledgements(string $type, string $packet, bool $expected)
    {
        $this->assertSame($expected, (new HoppieMessage('BAW123', $type, $packet))->isAcknowledgement());
    }
}
