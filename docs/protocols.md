# 协议 API 参考

> [English](en/protocols.md)

## Modbus TCP/RTU

### 连接配置

```php
'devices' => [
    'plc-001' => [
        'protocol' => 'modbus',
        'variant'  => 'tcp',        // tcp | rtu | ascii
        'host'     => '192.168.1.10',
        'port'     => 502,
        'unit_id'  => 1,
        'timeout'  => 3000,          // 毫秒
    ],
]
```

### 读取寄存器

```php
$conn = $manager->connect('plc-001');

// 单个寄存器
$result = $conn->read('40001');         // ['40001' => 42]

// 批量读取
$result = $conn->read(['40001', '40002']);  // ['40001' => 42, '40002' => 100]
```

### 写入寄存器

```php
$conn->write('40001', [100]);                         // 单寄存器写入
$conn->write(['40001', '40002'], [200, 300]);          // 多寄存器按索引
$conn->write(['40001', '40002'], ['40001' => 200, '40002' => 300]);  // 多寄存器按键名
```

### 地址格式

| 范围 | 类型 | 偏移计算 |
|-------|------|--------|
| 40001-49999 | 保持寄存器（读写） | 地址 - 40001 |
| 30001-39999 | 输入寄存器（只读） | 地址 - 30001 |
| 0-9999 | 原始偏移 | 直接使用 |

### 健康检查

```php
$health = $manager->health('plc-001');
echo $health->state->value;    // HEALTHY | DEGRADED | FAULT | CLOSED | CONNECTING
echo $health->latencyMs;       // 往返延迟（毫秒）
echo $health->lastError;       // 最后错误信息
```

## BACnet/IP

### 连接配置

```php
'devices' => [
    'bacnet-device' => [
        'protocol'  => 'bacnet',
        'variant'   => 'ip',
        'host'      => '192.168.1.50',
        'port'      => 47808,
        'device_id' => 1234,
        'timeout'   => 3000,
    ],
]
```

### 设备发现

```php
$conn = $manager->connect('bacnet-device');
$devices = $conn->discoverDevices(5); // 5 秒超时，Who-Is 广播
```

### 读取属性

```php
// 格式：ObjectType:ObjectInstance:PropertyId
$result = $conn->read('0:1:85');  // AnalogInput 1，PresentValue（当前值）
$result = $conn->read('0:2:85');  // AnalogInput 2，PresentValue
```

如果省略 PropertyId，默认使用 PresentValue (85)。

## EtherNet/IP

### 连接配置

```php
'devices' => [
    'eip-plc' => [
        'protocol' => 'ethernet-ip',
        'variant'  => 'tcp',
        'host'     => '192.168.1.20',
        'port'     => 44818,
        'timeout'  => 3000,
    ],
]
```

### 读取 CIP 标签

```php
$conn = $manager->connect('eip-plc');
$result = $conn->read('MyTag');          // ['MyTag' => <值>]
$result = $conn->read(['Tag1', 'Tag2']); // ['Tag1' => <v1>, 'Tag2' => <v2>]
```

EtherNet/IP 连接器在连接时自动注册 CIP 会话，断开时自动注销。

## OPC UA Binary

### 连接配置

```php
'devices' => [
    'opcua-server' => [
        'protocol'        => 'opc-ua',
        'variant'         => 'binary',
        'host'            => '192.168.1.100',
        'port'            => 4840,
        'timeout'         => 5000,
        'application_uri' => 'urn:myapp:industrial-protocols',
        'session_name'    => 'PHP-OPCUA-Client',
    ],
]
```

### 读取节点值

```php
$conn = $manager->connect('opcua-server');

// 读取节点（支持多种地址格式）
$result = $conn->read('ns=0;i=2258');        // CurrentTime
$result = $conn->read('i=2258');              // 默认 ns=0
$result = $conn->read('ns=2;s=Temperature');  // 字符串标识符

// 批量读取
$result = $conn->read(['ns=0;i=2258', 'ns=2;s=Temperature']);
```

### 写入节点值

```php
$conn->write('ns=2;s=SetPoint', [100.0]);
```

### 浏览地址空间

```php
$children = $conn->browse('i=85'); // 浏览 Objects 文件夹下的节点
```

### 地址格式

| 格式 | 示例 | 说明 |
|------|------|------|
| `ns=N;i=N` | `ns=0;i=2258` | 带命名空间的数字标识符 |
| `i=N` | `i=2258` | 不带命名空间的数字标识符（ns=0）|
| `ns=N;s=X` | `ns=2;s=Temperature` | 字符串标识符 |
| `s=X` | `s=MyVar` | 不带命名空间的字符串标识符 |

## Profinet NRT

> **注意：** Profinet 分为 RT（实时）和 NRT（非实时）两个通道。RT 通道需要 ERTEC 专用硬件芯片，PHP 无法实现。本包实现 NRT 通道：DCP 设备发现、Record Data 读写、诊断。

### 连接配置

```php
'devices' => [
    'pn-device' => [
        'protocol'  => 'profinet',
        'variant'   => 'nrt',
        'host'      => '192.168.1.30',
        'port'      => 34964,
        'transport' => 'udp',     // UDP（DCP）或 TCP（Record Data）
        'timeout'   => 5000,
    ],
]
```

### 设备发现（DCP）

```php
$conn = $manager->connect('pn-device');
$devices = $conn->discoverDevices(5); // DCP Identify 广播
// 返回: [['name' => 'pn-device-1', 'ip' => '192.168.1.30'], ...]
```

### 读取 Record Data

```php
// 地址格式：api:slot:subslot:index
$result = $conn->read('0:0:1:0xAFF0');  // 读取模块诊断数据
$result = $conn->read('0:1:1:0x0001');  // 读取模块参数
```

### 写入 Record Data

```php
$conn->write('0:0:1:0x0100', [0x0001]); // 写入参数
```

## Modbus RTU

### 连接配置

```php
'devices' => [
    'plc-rtu' => [
        'protocol'  => 'modbus',
        'variant'   => 'rtu',
        'device'    => '/dev/ttyUSB0',  // Linux 串口
        'baud_rate' => 19200,
        'parity'    => 'N',             // N | E | O
        'data_bits' => 8,
        'stop_bits' => 1,
        'unit_id'   => 1,
        'timeout'   => 3000,
    ],
]
```

## HART

### 连接配置

```php
'devices' => [
    'hart-device' => [
        'protocol' => 'hart',
        'device'   => '/dev/ttyUSB1',  // HART 调制解调器
        'address'  => 0,               // 轮询地址 0=单点, 1-15=多点
        'timeout'  => 5000,
    ],
]
```

### 读取

```php
$conn->read('pv');            // 主变量 (Primary Variable)
$conn->read('loop_current');   // 回路电流 (mA)
$conn->read('device_info');    // 设备信息 (厂商/型号/版本)
```

## CC-Link

### 连接配置

```php
'devices' => [
    'cclink-device' => [
        'protocol'  => 'cc-link',
        'variant'   => 'rs485',
        'device'    => '/dev/ttyUSB2',
        'baud_rate' => 156000,
        'station'   => 0,  // 主站=0
        'timeout'   => 3000,
    ],
]
```

## 现场总线桥接协议

以下现场总线协议通过 Bridge 层适配：

| 协议 | 所需硬件 | 厂商方案 |
|------|---------|---------|
| PROFIBUS DP/PA | RS-485 接口卡 | Siemens CP 5611, Anybus, Hilscher cifX |
| CANopen | CAN 接口 | PCAN-USB, IXXAT, SocketCAN |
| DeviceNet | CAN 接口 | Anybus DeviceNet Scanner |
| Foundation Fieldbus | FF H1 接口 | NI USB-8486, Softing FFusb |
| AS-Interface | AS-i Master | Bihl+Wiedemann, Pepperl+Fuchs |
| IO-Link | IO-Link Master | ifm AL1330, Balluff |
| CC-Link IE | 以太网网关 | CC-Link IE Field 网关 |

## 硬件桥接协议（EtherCAT / POWERLINK / SERCOS III / Profinet RT / TSN）

以下协议需要专用硬件芯片或实时内核，PHP 无法直接实现协议栈。本库通过 **Bridge 层** 适配厂商 C/C++ SDK 或网关硬件。

### 桥接方式

| 桥接器 | 说明 | 适用场景 |
|--------|------|---------|
| `ExternalProcessBridge` | 启动 C/C++ SDK 子进程，通过 stdin/stdout 通信 | 厂商提供命令行 SDK 工具 |
| `TcpGatewayBridge` | TCP/UDP 连接网关硬件 | Anybus / Hilscher / 自研网关 |

详细的厂商配置、设备型号和 SDK 路径请参阅 [厂商适配参考](vendors.md)。

### 桥接配置示例

```php
// industrial-protocols.php（设备配置）
use Erikwang2013\IndustrialProtocols\Bridge\ExternalProcessBridge;
use Erikwang2013\IndustrialProtocols\Bridge\TcpGatewayBridge;

return [
    'devices' => [
        // 方式 1：通过 C/C++ SDK 子进程
        'ethercat-device' => [
            'protocol' => 'ethercat',
            'bridge'   => new ExternalProcessBridge('/opt/ethercat-sdk/bin/ecat_master'),
        ],
        // 方式 2：通过网关硬件
        'powerlink-device' => [
            'protocol' => 'powerlink',
            'bridge'   => new TcpGatewayBridge('192.168.1.200', 5555),
        ],
    ],
];
```

```php
use Erikwang2013\IndustrialProtocols\EtherCat\EtherCatProtocol;
use Erikwang2013\IndustrialProtocols\Kernel;

$kernel = new Kernel(['config_path' => __DIR__ . '/industrial-protocols.php']);
$kernel->getProtocolRegistry()->register(new EtherCatProtocol());
$kernel->boot();

$conn = $kernel->getConnectionManager()->connect('ethercat-device');
$result = $conn->read('0x6000:0x01'); // CoE SDO 读取
```

### 支持的桥接协议

| 协议 | 所需硬件/SDK | Bridge 类型 |
|------|------------|------------|
| EtherCAT | Beckhoff TwinCAT SDK / SOEM (Simple Open EtherCAT Master) | ExternalProcessBridge |
| POWERLINK | openPOWERLINK stack / B&R Automation Studio | ExternalProcessBridge |
| SERCOS III | Bosch Rexroth SERCOS IP 核 / Hilscher netX | TcpGatewayBridge |
| Profinet RT/IRT | Siemens ERTEC / Hilscher netX | TcpGatewayBridge |
| TSN | TSN 网卡 (Intel I225-T1 / NXP SJA1110) + 802.1Qbv 驱动 | ExternalProcessBridge |

## LIN（汽车车身总线）

### 连接配置

```php
'devices' => [
    'lin-device' => [
        'protocol'  => 'lin',
        'variant'   => 'master',
        'device'    => '/dev/ttyUSB3',
        'baud_rate' => 19200,
        'timeout'   => 3000,
    ],
]
```

### 读取帧数据

```php
$conn->read('0x3C');  // 按 LIN PID 读取
$conn->read('0x3D');  // 读取另一个 PID
```

## K-Line（OBD-II 诊断）

### 连接配置

```php
'devices' => [
    'obd-ii' => [
        'protocol' => 'k-line',
        'device'   => '/dev/ttyUSB4',
        'baud_rate' => 10400,
        'timeout'  => 5000,
    ],
]
```

### OBD-II 诊断请求

```php
$conn->read('010C');  // PID 0x0C: 引擎转速 (RPM)
$conn->read('010D');  // PID 0x0D: 车速 (km/h)
$conn->read('0105');  // PID 0x05: 冷却液温度
```

## MQTT

### 连接配置

```php
'devices' => [
    'mqtt-broker' => [
        'protocol'   => 'mqtt',
        'host'       => '192.168.1.100',
        'port'       => 1883,
        'client_id'  => 'php-client',
        'keep_alive' => 60,
        'timeout'    => 5000,
    ],
]
```

### 发布与订阅

```php
$conn->write('sensors/temperature', ['23.5']); // 发布 QoS 0
$conn->read('sensors/#');    // 订阅通配符 # (多层匹配)
$conn->read('sensors/+');    // 订阅通配符 + (单层匹配)
```

## DNP3（电力自动化）

### 连接配置

```php
'devices' => [
    'rtu-001' => [
        'protocol' => 'dnp3',
        'host'     => '10.0.1.50',
        'port'     => 20000,
        'timeout'  => 5000,
    ],
]
```

### 数据读取

```php
$conn->read('30:1:5');   // Class 0: Group 30, Variation 1, Index 5
$conn->read('60:1:1');   // Class 1: Group 60, Variation 1, Index 1
```

## IEC 61850（变电站自动化）

### 连接配置

```php
'devices' => [
    'ied-001' => [
        'protocol' => 'iec61850',
        'variant'  => 'mms',
        'host'     => '10.0.1.100',
        'port'     => 102,
        'timeout'  => 5000,
    ],
]
```

`variant` 支持 `mms`（纯 PHP 实现）以及 `goose`、`sv`；`goose`/`sv` 需要在设备配置中提供 `bridge` 配置，否则启动连接时抛出异常。

### MMS 数据读取

```php
$conn->read('IED1/MMXU1.MX.A.phsA');    // 电流相量 A 相
$conn->read('IED1/MMXU1.MX.PhV.phsA');   // 电压相量 A 相
```

## HART-IP

HART over TCP/UDP，端口 5094。与串口 HART（`packages/hart/`）不同，通过 IP 网络连接 HART-IP 网关。

### 连接配置

```php
'devices' => [
    'hart-ip' => [
        'protocol' => 'hart-ip',
        'host'     => '192.168.1.150',
        'port'     => 5094,
        'timeout'  => 5000,
    ],
]
```

### 读取

```php
$conn->read('pv');           // 主变量
$conn->read('loop_current');  // 回路电流
```

## DALI（数字照明）

通过 DALI 网关（Lunatone/Helvar 等）桥接。

### 连接配置

```php
use Erikwang2013\IndustrialProtocols\Bridge\TcpGatewayBridge;

return [
    'devices' => [
        'dali-gw' => [
            'protocol' => 'dali',
            'bridge'   => new TcpGatewayBridge('192.168.1.200', 502),
        ],
    ],
];
```

### 照明控制

```php
$conn->write('0x00', [254]);  // 广播地址 0x00，调光至 100%
$conn->write('0x01', [128]);  // 灯具 1，调光至 50%
$conn->read('0x01');          // 读取灯具 1 状态
```

## 连接管理

### ConnectionManager API

```php
$manager = $kernel->getConnectionManager();

// 连接设备（默认 LAZY 策略）
$conn = $manager->connect('plc-001');

// 复用已有连接
$conn = $manager->getConnection('plc-001');

// 断开连接
$manager->disconnect('plc-001');

// 单设备健康检查
$health = $manager->health('plc-001');

// 全部设备健康检查
$allHealth = $manager->healthAll();

// 列出所有活跃连接
$connections = $manager->getAllConnections();

// 关闭所有连接
$manager->shutdown();
```

### 连接策略

| 策略 | 行为说明 |
|----------|----------|
| `LazyStrategy`（默认）| 首次使用时建立连接，按设备 ID 缓存复用 |
| `EagerStrategy` | 启动时连接所有已配置设备 |
| `PooledStrategy` | 为每个设备维护连接池，轮询分配 |

### 事件列表

内核基于 PSR-14 分发以下生命周期事件：

| 事件类 | 触发时机 |
|-------|------------|
| `KernelBootedEvent` | 内核启动完成 |
| `ConnectionConnectedEvent` | 设备连接建立 |
| `ConnectionDisconnectedEvent` | 设备连接关闭 |
| `GatewayRuleStartedEvent` | 网关规则开始执行 |
| `GatewayRuleCompletedEvent` | 网关规则执行完成 |
| `GatewayRuleFailedEvent` | 网关规则执行失败 |
| `GatewayCircuitBreakerEvent` | 网关规则熔断器打开 |

> `ConnectionStateChangedEvent`、`ConnectionRetryEvent`、`DataReadEvent`、`DataWriteEvent`、`DataErrorEvent`、`ProtocolRegisteredEvent` 事件类已定义，内核当前尚未主动分发，可在应用层自行使用或等待后续版本。
