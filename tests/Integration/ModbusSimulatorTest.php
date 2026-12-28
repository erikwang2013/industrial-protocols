<?php

/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\IndustrialProtocols\Tests\Integration;

use PHPUnit\Framework\TestCase;

class ModbusSimulatorTest extends TestCase
{
    private const HOST = '127.0.0.1';

    private int $port = 0;
    /** @var resource|null */
    private $proc = null;
    /** @var array<int, resource> */
    private array $pipes = [];

    protected function setUp(): void
    {
        $probe = stream_socket_server('tcp://' . self::HOST . ':0', $errno, $errstr);
        if ($probe === false) {
            $this->markTestSkipped("Cannot allocate test port: $errstr");
        }
        $this->port = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $script = dirname(__DIR__, 2) . '/docker/modbus-simulator/simulator.php';
        $env = array_merge(getenv() ?: [], [
            'MODBUS_HOST' => self::HOST,
            'MODBUS_PORT' => (string) $this->port,
        ]);
        $this->proc = proc_open([PHP_BINARY, $script], [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $this->pipes, null, $env);

        if (!is_resource($this->proc)) {
            $this->markTestSkipped('Unable to start Modbus simulator process');
        }
        stream_set_timeout($this->pipes[1], 5);
        $line = fgets($this->pipes[1]);
        if ($line === false || !str_contains($line, 'listening')) {
            $this->fail('Modbus simulator failed to start: ' . stream_get_contents($this->pipes[2]));
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) fclose($pipe);
        }
        if (is_resource($this->proc)) {
            proc_terminate($this->proc);
            proc_close($this->proc);
        }
        $this->pipes = [];
        $this->proc = null;
    }

    public function testReadsFragmentedAndCoalescedFrames(): void
    {
        $client = $this->connect();

        $fragmented = $this->readRequest(0x1234, 0, 1);
        fwrite($client, substr($fragmented, 0, 4));
        usleep(50000);
        fwrite($client, substr($fragmented, 4));
        $response = $this->readBytes($client, 11);

        $this->assertSame(11, strlen($response));
        $this->assertSame("\x12\x34", substr($response, 0, 2));
        $this->assertSame(0x03, ord($response[7]));
        $this->assertSame(2, ord($response[8]));
        $this->assertSame(42, unpack('n', substr($response, 9, 2))[1]);

        fwrite($client, $this->readRequest(0x0001, 0, 1) . $this->readRequest(0x0002, 1, 1));
        $responses = $this->readBytes($client, 22);

        $this->assertSame(22, strlen($responses));
        $this->assertSame(42, unpack('n', substr($responses, 9, 2))[1]);
        $this->assertSame("\x00\x02", substr($responses, 11, 2));
        $this->assertSame(100, unpack('n', substr($responses, 20, 2))[1]);
        fclose($client);
    }

    public function testRejectsOutOfRangeQuantity(): void
    {
        $client = $this->connect();

        fwrite($client, $this->readRequest(0x0009, 0, 126));
        $response = $this->readBytes($client, 9);

        $this->assertSame(9, strlen($response));
        $this->assertSame(0x83, ord($response[7]));
        $this->assertSame(0x03, ord($response[8]));
        fclose($client);
    }

    public function testWriteSingleRegisterIsReadBack(): void
    {
        $client = $this->connect();

        $write = pack('nnn', 7, 0, 6) . chr(1) . chr(6) . pack('nn', 2, 999);
        fwrite($client, $write);
        $echo = $this->readBytes($client, 12);
        $this->assertSame($write, $echo);

        fwrite($client, $this->readRequest(8, 2, 1));
        $response = $this->readBytes($client, 11);
        $this->assertSame(999, unpack('n', substr($response, 9, 2))[1]);
        fclose($client);
    }

    public function testRejectsNonZeroProtocolId(): void
    {
        $client = $this->connect();

        fwrite($client, pack('nnn', 0x0011, 1, 6) . chr(1) . chr(3) . pack('nn', 0, 1));
        $response = $this->readBytes($client, 9);

        $this->assertSame(9, strlen($response));
        $this->assertSame("\x00\x11", substr($response, 0, 2));
        $this->assertSame("\x00\x00", substr($response, 2, 2));
        $this->assertSame(0x83, ord($response[7]));
        $this->assertSame(0x01, ord($response[8]));
        fclose($client);
    }

    public function testRejectsOversizedFunctionFrames(): void
    {
        $client = $this->connect();

        // FC06 with MBAP length 8 (14-byte frame) must not echo the trailing bytes or write the register.
        fwrite($client, pack('nnn', 0x0012, 0, 8) . chr(1) . chr(6) . pack('nn', 2, 999) . "\xAA\xBB");
        $response = $this->readBytes($client, 9);

        $this->assertSame(9, strlen($response));
        $this->assertSame(0x86, ord($response[7]));
        $this->assertSame(0x03, ord($response[8]));

        fwrite($client, $this->readRequest(0x0013, 2, 1));
        $readBack = $this->readBytes($client, 11);
        $this->assertSame(255, unpack('n', substr($readBack, 9, 2))[1]);

        // FC03 with MBAP length 8 (14-byte frame) is also rejected.
        fwrite($client, pack('nnn', 0x0014, 0, 8) . chr(1) . chr(3) . pack('nn', 0, 1) . "\x00\x00");
        $response = $this->readBytes($client, 9);
        $this->assertSame(9, strlen($response));
        $this->assertSame(0x83, ord($response[7]));
        $this->assertSame(0x03, ord($response[8]));
        fclose($client);
    }

    public function testRejectsTruncatedFunctionFrames(): void
    {
        $client = $this->connect();

        // MBAP length 4 (10-byte frame) is too short for FC03.
        fwrite($client, pack('nnn', 0x0015, 0, 4) . chr(1) . chr(3) . pack('n', 0));
        $response = $this->readBytes($client, 9);

        $this->assertSame(9, strlen($response));
        $this->assertSame(0x83, ord($response[7]));
        $this->assertSame(0x03, ord($response[8]));
        fclose($client);
    }

    /** @return resource */
    private function connect()
    {
        $client = stream_socket_client('tcp://' . self::HOST . ':' . $this->port, $errno, $errstr, 5);
        $this->assertNotFalse($client, "Connect failed: $errstr");
        stream_set_timeout($client, 5);
        return $client;
    }

    private function readRequest(int $tid, int $start, int $quantity): string
    {
        return pack('nnn', $tid, 0, 6) . chr(1) . chr(3) . pack('nn', $start, $quantity);
    }

    /** @param resource $client */
    private function readBytes($client, int $length): string
    {
        $data = '';
        $deadline = microtime(true) + 5;
        while (strlen($data) < $length && microtime(true) < $deadline) {
            $chunk = fread($client, $length - strlen($data));
            if ($chunk === false) break;
            if ($chunk === '') {
                if (feof($client)) break;
                usleep(10000);
                continue;
            }
            $data .= $chunk;
        }
        return $data;
    }
}
