# 框架集成指南

> [English](en/framework-integration.md)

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

注册多个协议后再启动：

```php
$registry = $kernel->getProtocolRegistry();
$registry->register(new ModbusProtocol());
$registry->register(new BacnetProtocol());
$registry->register(new EtherNetIPProtocol());
$kernel->boot();
```

Plain PHP 适配器会在未检测到任何已知框架时自动回退生效。Kernel 不会自动注册协议：请手动 `register()`，或调用 `$kernel->getProtocolRegistry()->autoDiscover(__DIR__ . '/vendor/composer/installed.json');`。

---

## Laravel

### 安装

发布配置文件：

```bash
php artisan vendor:publish --tag=industrial-protocols-config
```

生成 `config/industrial-protocols.php`。

### 服务注册

`IndustrialProtocolsServiceProvider` 自动将 Kernel 注册为单例并绑定到 `'industrial-protocols'`。`vendor:publish` 时发布配置文件，同时注册 Artisan 命令。

### 注册协议

在 `AppServiceProvider` 中注册协议实现：

```php
use Erikwang2013\IndustrialProtocols\Kernel;
use Erikwang2013\IndustrialProtocols\Modbus\ModbusProtocol;

public function boot(): void
{
    $kernel = app(Kernel::class);
    $kernel->getProtocolRegistry()->register(new ModbusProtocol());
    $kernel->boot();
}
```

### 使用 Facade

```php
use Erikwang2013\IndustrialProtocols\Framework\Laravel\IndustrialProtocolsFacade;

$result = IndustrialProtocolsFacade::getConnectionManager()->connect('plc-001')->read('40001');
```

Facade 代理到 `app('industrial-protocols')`，返回已启动的 Kernel 实例。Laravel 适配器不会自动发现协议包，请在服务提供者中手动注册（如上）或在启动前调用 `autoDiscover()`。

### Artisan 命令

```bash
# 连接设备并显示健康状态
php artisan industrial:connect plc-001

# 列出所有网关规则
php artisan industrial:gateway:list
```

### Octane 兼容

Laravel 适配器的 `isLongRunning()` 会检测 Octane 常驻环境（存在 `Laravel\Octane\Octane` 且非控制台）；适配器本身不修改内核配置，常驻运行时请按需选择协程适配器与连接策略。

---

## Webman

### 插件配置

内核包提供 `config/plugin/industrial-protocols/kernel/process.php` 与 `app.php`，Webman 会自动加载该插件配置并启动 `ProtocolProcess`：

```php
// config/plugin/industrial-protocols/kernel/process.php
return [
    'industrial_protocols' => [
        'handler' => Erikwang2013\IndustrialProtocols\Framework\Webman\ProtocolProcess::class,
        'count'   => 1,
    ],
];
```

`ProtocolProcess` 在 Worker 启动时初始化 Kernel，协议自动发现扫描 `vendor/composer/installed.json` 中的已安装协议包。配置文件路径为 `config/plugin/industrial-protocols/kernel/config/industrial-protocols.php`，文件不存在时回退到内核自带的默认配置。

### 使用方式

`ProtocolProcess` 内部持有自己的 Kernel 实例，没有全局单例访问方法；在控制器或自定义进程中可直接创建 Kernel：

```php
use Erikwang2013\IndustrialProtocols\Kernel;

$configPath = config_path() . '/plugin/industrial-protocols/kernel/config/industrial-protocols.php';
$kernel = new Kernel(['config_path' => $configPath]);
$kernel->getProtocolRegistry()->autoDiscover(base_path() . '/vendor/composer/installed.json');
$kernel->boot();

$conn = $kernel->getConnectionManager()->connect('plc-001');
```

---

## Hyperf

### ConfigProvider

内核通过 `composer.json` 的 `extra.hyperf.config` 声明 `ConfigProvider`，`composer require` 后 Hyperf 会自动读取并合并，**无需手动绑定**：

```php
'dependencies' => [
    Kernel::class => static fn (): Kernel => KernelFactory::create(),
],
'commands' => [ConnectCommand::class, GatewayListCommand::class],
```

配置放在 Hyperf 约定的合并目录 `config/autoload/industrial-protocols.php`。该文件不存在时回退到内核自带的默认配置，因此 `composer require` 后即可启动。

### DI 容器访问

```php
use Erikwang2013\IndustrialProtocols\Kernel;
use Hyperf\Context\ApplicationContext;

$kernel = ApplicationContext::getContainer()->get(Kernel::class);
$conn = $kernel->getConnectionManager()->connect('plc-001');
```

### 命令

```bash
php bin/hyperf.php industrial:connect plc-001
php bin/hyperf.php industrial:gateway:list
```

Hyperf 适配器声明 `isLongRunning() === true`；内核的协程适配器与连接策略（如 `PooledStrategy`）可在常驻 Worker 中按需启用。

---

## ThinkPHP

### 配置文件

`IndustrialProtocolsService` 默认读取应用根目录下的 `config/industrial-protocols.php`。文件不存在时内核会抛出 `RuntimeException`（该适配器当前不回退到内核自带默认配置），请先从内核包复制一份：

```bash
cp vendor/erikwang2013/industrial-protocols-kernel/config/industrial-protocols.php config/industrial-protocols.php
```

也可以在 `boot()` 时显式传入配置路径。

### 服务启动

```php
use Erikwang2013\IndustrialProtocols\Framework\ThinkPHP\IndustrialProtocolsService;

$kernel = IndustrialProtocolsService::boot();
$conn = $kernel->getConnectionManager()->connect('plc-001');

// 后续获取单例
$kernel = IndustrialProtocolsService::kernel();

// 使用完毕后关闭
IndustrialProtocolsService::shutdown();
```

服务类内部维护一个静态 Kernel 单例，启动时自动从 `vendor/composer/installed.json` 发现协议包。

> **注意：** 不要把 `IndustrialProtocolsService` 写入 `app/service.php`。它不继承 `think\Service`，ThinkPHP 8 在 `App::bootService()` 中会抛出 `TypeError`；内核也未声明 `extra.think.services`，`php think service:discover` 不会发现该服务。请在入口或控制器中手动调用 `IndustrialProtocolsService::boot()`。

---

## Yii2

### Bootstrap 注册

将 Bootstrap 类添加到 Yii2 应用配置：

```php
'bootstrap' => [
    'industrial-protocols' => Erikwang2013\IndustrialProtocols\Framework\Yii2\Bootstrap::class,
],
```

### 使用组件

```php
$kernel = Yii::$app->get('industrial-protocols');
$conn = $kernel->getConnectionManager()->connect('plc-001');
```

Bootstrap 类自动从 `vendor/composer/installed.json` 发现协议，并将 Kernel 注册为 Yii 应用组件。

---

## Yii3

Yii3 没有 `Yii::$app` 这样的全局应用对象，Kernel 通过 DI 容器构建。

### 注册 Kernel

在 `config/common/di.php` 中把 `Kernel` 指向工厂类：

```php
use Erikwang2013\IndustrialProtocols\Framework\Yii3\KernelFactory;
use Erikwang2013\IndustrialProtocols\Kernel;

return [
    Kernel::class => [KernelFactory::class, 'create'],
];
```

Yii3 容器默认共享实例，因此 `$container->get(Kernel::class)` 拿到的就是同一个已启动的 Kernel。

### 使用

```php
$kernel = $container->get(Kernel::class);
$conn = $kernel->getConnectionManager()->connect('plc-001');
$result = $conn->read('40001');
```

工厂默认按**工作目录**定位 `config/industrial-protocols.php` 与 `vendor/composer/installed.json`。
若应用根目录不是工作目录（例如 Web 入口在 `public/`），显式传入路径：

```php
use Erikwang2013\IndustrialProtocols\Framework\Yii3\KernelFactory;
use Erikwang2013\IndustrialProtocols\Kernel;

return [
    Kernel::class => static fn (): Kernel => KernelFactory::create(
        dirname(__DIR__, 2) . '/config/industrial-protocols.php',
    ),
];
```

### 常驻进程

RoadRunner 下适配器通过 `RR_MODE` 环境变量识别常驻 Worker，Swoole 下通过扩展探测，`isLongRunning()` 返回 `true`。

---

## 框架检测

内核按以下优先级自动检测运行的框架：

```
Laravel → Webman → Hyperf → ThinkPHP → Yii2 → Yii3 → Plain PHP
```

每个适配器实现 `FrameworkAdapterInterface`：

| 方法 | 用途 |
|--------|---------|
| `detect()` | 当前是否该框架 |
| `getName()` | 框架标识字符串 |
| `registerConfig()` | 注册/发布配置文件 |
| `registerServices()` | 注册容器绑定 |
| `registerCommands()` | 注册 CLI 命令 |
| `getConfigPath()` | 返回解析后的配置路径 |
| `isLongRunning()` | Swoole/Octane/Workerman 环境返回 true |
