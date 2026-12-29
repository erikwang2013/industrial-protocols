# Framework Integration Guide

> [中文](../framework-integration.md)

## Plain PHP

```php
use Erikwang2013\IndustrialProtocols\Kernel;
use Erikwang2013\IndustrialProtocols\Modbus\ModbusProtocol;

require 'vendor/autoload.php';

$kernel = new Kernel(['config_path' => __DIR__ . '/industrial-protocols.php']);
$kernel->getProtocolRegistry()->register(new ModbusProtocol());
$kernel->boot();

$conn = $kernel->getConnectionManager()->connect('plc-001');
$result = $conn->read('40001');
$kernel->shutdown();
```

The Plain PHP adapter is a fallback and does not auto-discover protocols. Register them with `$kernel->getProtocolRegistry()->register(...)` or call `autoDiscover(__DIR__ . '/vendor/composer/installed.json')` before `boot()`.

## Laravel

```bash
php artisan vendor:publish --tag=industrial-protocols-config
```

Register protocols in a service provider before using the kernel:

```php
use Erikwang2013\IndustrialProtocols\Kernel;
use Erikwang2013\IndustrialProtocols\Modbus\ModbusProtocol;

$kernel = app(Kernel::class);
$kernel->getProtocolRegistry()->register(new ModbusProtocol());
$kernel->boot();
```

```php
use Erikwang2013\IndustrialProtocols\Framework\Laravel\IndustrialProtocolsFacade;
$result = IndustrialProtocolsFacade::getConnectionManager()->connect('plc-001')->read('40001');
```

The Laravel adapter does not auto-discover installed protocol packages; register them explicitly or call `autoDiscover()`.

```bash
php artisan industrial:connect plc-001
php artisan industrial:gateway:list
```

### Octane compatibility

`LaravelAdapter::isLongRunning()` detects an Octane environment (`Laravel\Octane\Octane` present and not running in console). The adapter itself does not change kernel configuration; choose coroutine adapters and connection strategies explicitly for long-running workers.

## Webman

The kernel package ships `config/plugin/industrial-protocols/kernel/process.php` and `app.php`; Webman loads them and starts `ProtocolProcess`:

```php
// config/plugin/industrial-protocols/kernel/process.php
return [
    'industrial_protocols' => [
        'handler' => Erikwang2013\IndustrialProtocols\Framework\Webman\ProtocolProcess::class,
        'count'   => 1,
    ],
];
```

`ProtocolProcess` boots the kernel on worker start and auto-discovers protocols from `vendor/composer/installed.json`. The kernel config file is `config/plugin/industrial-protocols/kernel/config/industrial-protocols.php`, falling back to the kernel's bundled defaults when absent.

`ProtocolProcess` keeps its kernel private and offers no global accessor; create a kernel in your controller or custom process:

```php
use Erikwang2013\IndustrialProtocols\Kernel;

$configPath = config_path() . '/plugin/industrial-protocols/kernel/config/industrial-protocols.php';
$kernel = new Kernel(['config_path' => $configPath]);
$kernel->getProtocolRegistry()->autoDiscover(base_path() . '/vendor/composer/installed.json');
$kernel->boot();

$conn = $kernel->getConnectionManager()->connect('plc-001');
```

## Hyperf

### ConfigProvider

The kernel declares its `ConfigProvider` through `composer.json` `extra.hyperf.config`, so Hyperf reads and
merges it automatically after `composer require` — **no manual binding**:

```php
'dependencies' => [
    Kernel::class => static fn (): Kernel => KernelFactory::create(),
],
'commands' => [ConnectCommand::class, GatewayListCommand::class],
```

Configuration goes in Hyperf's merge directory, `config/autoload/industrial-protocols.php`. When that file
does not exist the kernel falls back to its own bundled defaults, so it boots straight after `composer require`.

### Container access

```php
use Erikwang2013\IndustrialProtocols\Kernel;
use Hyperf\Context\ApplicationContext;

$kernel = ApplicationContext::getContainer()->get(Kernel::class);
$conn = $kernel->getConnectionManager()->connect('plc-001');
```

### Commands

```bash
php bin/hyperf.php industrial:connect plc-001
php bin/hyperf.php industrial:gateway:list
```

The Hyperf adapter reports `isLongRunning() === true`; enable kernel coroutine adapters and connection strategies (such as `PooledStrategy`) explicitly for throughput in a persistent worker.

## ThinkPHP

### Configuration file

`IndustrialProtocolsService` reads `config/industrial-protocols.php` under the application root by default. When that file is missing the kernel throws a `RuntimeException` (this adapter does not fall back to the kernel's bundled defaults), so copy it from the kernel package first:

```bash
cp vendor/erikwang2013/industrial-protocols-kernel/config/industrial-protocols.php config/industrial-protocols.php
```

You can also pass an explicit path to `boot()`.

### Service startup

```php
use Erikwang2013\IndustrialProtocols\Framework\ThinkPHP\IndustrialProtocolsService;

$kernel = IndustrialProtocolsService::boot();
$conn = $kernel->getConnectionManager()->connect('plc-001');

// Fetch the singleton later
$kernel = IndustrialProtocolsService::kernel();

// Shut down when done
IndustrialProtocolsService::shutdown();
```

The service keeps a static Kernel singleton and auto-discovers protocol packages from `vendor/composer/installed.json`.

> **Note:** do not add `IndustrialProtocolsService` to `app/service.php`. It does not extend `think\Service`, so ThinkPHP 8 throws a `TypeError` in `App::bootService()`; the kernel also declares no `extra.think.services`, so `php think service:discover` does not discover it. Call `IndustrialProtocolsService::boot()` manually from your entry point or controller.

## Yii2

```php
$kernel = Yii::$app->get('industrial-protocols');
```

## Yii3

Yii3 has no global application object such as `Yii::$app`, so the Kernel is built through the DI container.

### Registering the Kernel

Point `Kernel` at the factory class in `config/common/di.php`:

```php
use Erikwang2013\IndustrialProtocols\Framework\Yii3\KernelFactory;
use Erikwang2013\IndustrialProtocols\Kernel;

return [
    Kernel::class => [KernelFactory::class, 'create'],
];
```

The Yii3 container is shared by default, so `$container->get(Kernel::class)` returns the same booted kernel every time.

### Usage

```php
$kernel = $container->get(Kernel::class);
$conn = $kernel->getConnectionManager()->connect('plc-001');
$result = $conn->read('40001');
```

The factory resolves `config/industrial-protocols.php` and `vendor/composer/installed.json` relative to the
**working directory**. When the application root is not the working directory (a web entry script under
`public/`, for example), pass the paths explicitly:

```php
use Erikwang2013\IndustrialProtocols\Framework\Yii3\KernelFactory;
use Erikwang2013\IndustrialProtocols\Kernel;

return [
    Kernel::class => static fn (): Kernel => KernelFactory::create(
        dirname(__DIR__, 2) . '/config/industrial-protocols.php',
    ),
];
```

### Long-running processes

Under RoadRunner the adapter detects a persistent worker through the `RR_MODE` environment variable,
and under Swoole by extension detection; `isLongRunning()` returns `true` in both cases.

---

## Framework Detection Priority

`Laravel → Webman → Hyperf → ThinkPHP → Yii2 → Yii3 → Plain PHP`
