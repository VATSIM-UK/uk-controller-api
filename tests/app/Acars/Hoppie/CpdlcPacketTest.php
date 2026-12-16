<?php

namespace App\Acars\Hoppie;

use App\BaseUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CpdlcPacketTest extends BaseUnitTestCase
{
    public static function validPacketProvider(): array
    {
        return [
            'no reply id' => [
                '/data2/1//Y/REQUEST LOGON',
                new CpdlcPacket(1, null, CpdlcResponseType::Yes, 'REQUEST LOGON'),
            ],
            'reply' => [
                '/data2/5/1234/N/WILCO',
                new CpdlcPacket(5, 1234, CpdlcResponseType::No, 'WILCO'),
            ],
            'text with slashes and at signs' => [
                '/data2/1790//R/@BAW123@ CLRD TO @KJFK@ OFF @27R@ VIA @CPT3J@ NEXT FREQ @121.980@ 1/2 SPEED',
                new CpdlcPacket(
                    1790,
                    null,
                    CpdlcResponseType::Roger,
                    '@BAW123@ CLRD TO @KJFK@ OFF @27R@ VIA @CPT3J@ NEXT FREQ @121.980@ 1/2 SPEED'
                ),
            ],
            'lower case' => [
                '/DATA2/2//wu/CLIMB TO @FL350@',
                new CpdlcPacket(2, null, CpdlcResponseType::WilcoUnable, 'CLIMB TO @FL350@'),
            ],
            'surrounding whitespace' => [
                "  /data2/3//NE/STANDBY \n",
                new CpdlcPacket(3, null, CpdlcResponseType::NotRequired, 'STANDBY'),
            ],
            'affirm negative' => [
                '/data2/4//AN/CONFIRM ATIS',
                new CpdlcPacket(4, null, CpdlcResponseType::AffirmNegative, 'CONFIRM ATIS'),
            ],
            'empty text' => [
                '/data2/4/3/N/',
                new CpdlcPacket(4, 3, CpdlcResponseType::No, ''),
            ],
        ];
    }

    #[DataProvider('validPacketProvider')]
    public function testItParsesPackets(string $packet, CpdlcPacket $expected)
    {
        $this->assertEquals($expected, CpdlcPacket::parse($packet));
    }

    public static function invalidPacketProvider(): array
    {
        return [
            'empty' => [''],
            'plain text' => ['REQUEST PREDEP CLEARANCE'],
            'wrong prefix' => ['/data1/1//Y/HELLO'],
            'missing leading slash' => ['data2/1//Y/HELLO'],
            'too few parts' => ['/data2/1//Y'],
            'non numeric id' => ['/data2/A//Y/HELLO'],
            'non numeric reply id' => ['/data2/1/B/Y/HELLO'],
            'missing id' => ['/data2///Y/HELLO'],
            'unknown response type' => ['/data2/1//X/HELLO'],
        ];
    }

    #[DataProvider('invalidPacketProvider')]
    public function testItReturnsNullForInvalidPackets(string $packet)
    {
        $this->assertNull(CpdlcPacket::parse($packet));
    }

    public function testItFormatsPacketWithoutReplyId()
    {
        $this->assertSame(
            '/data2/12//NE/DEPART MESSAGE REQUEST RECEIVED',
            (new CpdlcPacket(12, null, CpdlcResponseType::NotRequired, 'DEPART MESSAGE REQUEST RECEIVED'))->toString()
        );
    }

    public function testItFormatsReplyPacket()
    {
        $this->assertSame(
            '/data2/13/5/NE/CLEARANCE CONFIRMED',
            (string) new CpdlcPacket(13, 5, CpdlcResponseType::NotRequired, 'CLEARANCE CONFIRMED')
        );
    }

    public function testFormattingRoundTrips()
    {
        $packet = '/data2/1790//R/@BAW123@ CLRD TO @KJFK@ 1/2';
        $this->assertSame($packet, CpdlcPacket::parse($packet)->toString());
    }
}
