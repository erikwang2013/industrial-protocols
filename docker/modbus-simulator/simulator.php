<?php
// Simple Modbus TCP simulator
// Responds to FC 0x03 (Read Holding Registers) and FC 0x06 (Write Single Register)

$host = getenv('MODBUS_HOST') ?: '0.0.0.0';
$port = (int) (getenv('MODBUS_PORT') ?: 502);

$server = stream_socket_server("tcp://$host:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "Failed to create server: [$errno] $errstr\n");
    exit(1);
}

echo "Modbus Simulator listening on $host:$port\n";

// Simulated register values
$registers = [
    0 => 42,    // 40001 -> 42
    1 => 100,   // 40002 -> 100
    2 => 255,   // 40003 -> 255
];

function exceptionResponse(string $tid, int $unitId, int $funcCode, int $code): string
{
    return $tid . pack('n', 0) . pack('n', 3)
        . chr($unitId) . chr(($funcCode | 0x80) & 0xFF) . chr($code);
}

function handleRequest(string $request, array &$registers): string
{
    $tid      = substr($request, 0, 2);
    $protocolId = unpack('n', substr($request, 2, 2))[1];
    $unitId   = ord($request[6]);
    $funcCode = ord($request[7]);

    echo "Request: TID=" . bin2hex($tid) . " Unit=$unitId FC=$funcCode\n";

    if ($protocolId !== 0) {
        echo "  Invalid protocol id: $protocolId\n";
        return exceptionResponse($tid, $unitId, $funcCode, 0x01);
    }

    switch ($funcCode) {
        case 0x03: // Read Holding Registers
            if (strlen($request) !== 12) {
                return exceptionResponse($tid, $unitId, $funcCode, 0x03);
            }
            $startAddr = unpack('n', substr($request, 8, 2))[1];
            $quantity  = unpack('n', substr($request, 10, 2))[1];
            echo "  Read Holding: start=$startAddr count=$quantity\n";

            if ($quantity < 1 || $quantity > 125) {
                return exceptionResponse($tid, $unitId, $funcCode, 0x03);
            }
            if ($startAddr + $quantity > 0x10000) {
                return exceptionResponse($tid, $unitId, $funcCode, 0x02);
            }

            $data = '';
            for ($i = 0; $i < $quantity; $i++) {
                $val = $registers[$startAddr + $i] ?? 0;
                $data .= pack('n', $val);
            }
            return $tid . pack('n', 0) . pack('n', 3 + strlen($data))
                . chr($unitId) . chr(0x03) . chr(strlen($data)) . $data;

        case 0x06: // Write Single Register
            if (strlen($request) !== 12) {
                return exceptionResponse($tid, $unitId, $funcCode, 0x03);
            }
            $addr  = unpack('n', substr($request, 8, 2))[1];
            $value = unpack('n', substr($request, 10, 2))[1];
            $registers[$addr] = $value;
            echo "  Write: addr=$addr value=$value\n";
            // Echo back the 12-byte request as response
            return substr($request, 0, 12);

        default:
            echo "  Unsupported function code: $funcCode\n";
            return exceptionResponse($tid, $unitId, $funcCode, 0x01);
    }
}

while ($client = @stream_socket_accept($server, -1)) {
    echo "Client connected\n";
    stream_set_timeout($client, 5);

    $buffer = '';
    $close = false;
    while (!$close && !feof($client)) {
        $chunk = @fread($client, 260);
        if ($chunk === false || $chunk === '') break;
        $buffer .= $chunk;

        // MBAP length counts unit id + PDU (2..254), so one ADU is at most 260 bytes.
        while (strlen($buffer) >= 7) {
            $length = unpack('n', substr($buffer, 4, 2))[1];
            if ($length < 2 || $length > 254) {
                echo "  Invalid MBAP length: $length\n";
                $close = true;
                break;
            }
            $frameLength = 6 + $length;
            if (strlen($buffer) < $frameLength) break;

            $request = substr($buffer, 0, $frameLength);
            $buffer = substr($buffer, $frameLength);
            fwrite($client, handleRequest($request, $registers));
        }
    }

    fclose($client);
    echo "Client disconnected\n";
}
