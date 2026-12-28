<?php

/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

namespace Erikwang2013\IndustrialProtocols\Tests\Integration;

use Erikwang2013\IndustrialProtocols\Connection\ConnectionState;
use Erikwang2013\IndustrialProtocols\Kernel;
use Erikwang2013\IndustrialProtocols\Modbus\ModbusProtocol;
use PHPUnit\Framework\TestCase;

class KernelModbusIntegrationTest extends TestCase
{
    public function testFullFlowKernelWithModbus(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($server, "Cannot allocate test port: $errstr");
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        $configPath = sys_get_temp_dir() . '/integration-' . uniqid() . '.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'devices' => [
                'test-plc' => [
                    'protocol' => 'modbus',
                    'variant'  => 'tcp',
                    'host'     => '127.0.0.1',
                    'port'     => $port,
                    'unit_id'  => 1,
                    'timeout'  => 2000,
                ],
            ],
            'gateway' => ['rules' => []],
            'health_check_interval' => 30,
        ], true) . ';');

        // Fake Modbus server runs in a separate process (proc_open) so tests
        // work even when pcntl_fork is unavailable (e.g. with swoole loaded)
        $stub = str_replace('__PORT__', (string) $port, <<<'STUB'
            $server = stream_socket_server('tcp://127.0.0.1:__PORT__');
            echo "READY\n";
            flush();
            $client = @stream_socket_accept($server, 5);
            if ($client) {
                fread($client, 256);
                $tid = "\x00\x01";
                $response = $tid . hex2bin('00000005010302002A');
                fwrite($client, $response);
                fclose($client);
            }
            fclose($server);
STUB);
        $proc = proc_open([PHP_BINARY, '-r', $stub], [1 => ['pipe', 'w']], $pipes);

        try {
            $this->assertIsResource($proc, 'Unable to start fake Modbus server');
            stream_set_timeout($pipes[1], 5);
            $this->assertSame("READY\n", fgets($pipes[1]), 'Fake Modbus server did not report READY');

            $kernel = new Kernel(['config_path' => $configPath]);
            $kernel->getProtocolRegistry()->register(new ModbusProtocol());
            $kernel->boot();

            $conn = $kernel->getConnectionManager()->connect('test-plc');
            $this->assertTrue($conn->isConnected());

            $result = $conn->read('40001');
            $this->assertSame(42, $result['40001']);

            $health = $kernel->getConnectionManager()->health('test-plc');
            $this->assertSame(ConnectionState::HEALTHY, $health->state);

            $kernel->shutdown();
        } finally {
            if (isset($pipes[1]) && is_resource($pipes[1])) fclose($pipes[1]);
            if (is_resource($proc)) proc_close($proc);
            if (file_exists($configPath)) unlink($configPath);
        }
    }

    public function testPlainPhpAdapterUsage(): void
    {
        $configPath = sys_get_temp_dir() . '/quickstart-' . uniqid() . '.php';
        file_put_contents($configPath, '<?php return ' . var_export([
            'devices' => [
                'plc-001' => [
                    'protocol' => 'modbus',
                    'host'     => '192.168.1.10',
                    'port'     => 502,
                    'unit_id'  => 1,
                    'timeout'  => 3000,
                ],
            ],
            'gateway' => ['rules' => []],
            'health_check_interval' => 30,
        ], true) . ';');

        try {
            $kernel = new Kernel(['config_path' => $configPath]);
            $kernel->getProtocolRegistry()->register(new ModbusProtocol());
            $kernel->boot();

            $this->assertSame('plain', $kernel->getFramework()->getName());

            $kernel->shutdown();
        } finally {
            if (file_exists($configPath)) unlink($configPath);
        }
    }
}
