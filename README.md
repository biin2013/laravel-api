# biin2013/laravel-api

一个面向 Laravel 13 的基础 API 开发扩展包。安装后即可获得统一的 JSON/XML 响应、错误码注册表、基于 Sanctum 的 access_token 认证、API 日志和模块化插拔能力。业务项目只需安装本包，然后专注编写业务代码。

## 要求

- PHP 8.3+
- Laravel 13
- laravel/sanctum 4.x

## 安装

```bash
composer require biin2013/laravel-api
```

本包使用 Laravel 包自动发现，`ApiServiceProvider` 与 `Resp` 门面别名会自动注册，无需手动配置。

发布配置与迁移：

```bash
php artisan vendor:publish --tag=api-config
php artisan vendor:publish --tag=api-migrations
php artisan vendor:publish --tag=api-translations   # 如需修改内置错误文案
php artisan migrate
```

## 统一响应

所有响应固定为三个字段，成功 `code` 为 0，失败为非 0：

```json
{ "code": 0, "message": "ok", "data": [] }
```

**所有响应的 HTTP 状态码恒为 200**，成功与错误类别完全由响应体的 `code` 区分。api 错误码复用标准 HTTP 状态码（未认证 `401`、校验失败 `422`、未找到 `404`、限流 `429`、服务端错误 `500` 等），业务码使用各模块自己的编号段。该策略由 `config/api.php` 的 `http_status.fixed`（默认 200）在响应工厂处统一强制。若需让 HTTP 状态跟随 code，将 `fixed` 设为 `null` 即可：api 码（400–599）直接作为 HTTP 状态，其余（含业务码）走 `default`。本包只管辖 1000 以内的 api 码，1000+ 由各模块/业务自行注册，本包不预置其码段映射。

常用状态码已定义为常量 `Biin2013\LaravelApi\Support\HttpStatus`，业务代码与配置均用它避免魔法数字：

```php
use Biin2013\LaravelApi\Support\HttpStatus;

throw ApiException::of(HttpStatus::NOT_FOUND);                  // code 404，文案按 code 从翻译文件查
throw ApiException::of(HttpStatus::CONFLICT, message: '已存在');  // code 409，覆盖文案
```

> 注意：控制器 `handle()` 中直接返回的完整 `Response` 对象（如文件下载）会原样透传，不经过统一信封。这类响应不受 fixed 约束，由业务自行决定状态码。

在 Controller 中使用门面或辅助函数：

```php
use Biin2013\LaravelApi\Facades\Resp;

// 返回成功
return Resp::ok(['id' => 1]);            // 直接返回 HTTP 响应
return Resp::success(['id' => 1]);       // 返回 ApiResponse 值对象

// 返回失败（message 自动取自错误码注册表）
return Resp::error(10001);
return Resp::fail(10001, '订单不存在');   // 临时覆盖消息
```

辅助函数：`api_ok()`、`api_error()`、`api_success()`、`api_fail()`、`api_envelope()`。

字段与成功码在 `config/api.php` 的 `envelope` 中可配置。切换 XML 只需设置：

```dotenv
API_RESPONSE_FORMAT=xml
```

也可绑定自定义的 `ResponseInterface` 实现来支持多种格式。

## Single Action Controller 基类

业务控制器继承 `ApiController`，只需要实现 `handle()`，接收参数与响应封装由基类契约统一处理。

```php
use Biin2013\LaravelApi\Http\Controllers\ApiController;
use Illuminate\Http\Request;

final class ShowGoodsController extends ApiController
{
    public function handle(Request $request, string $id): array
    {
        // 只写业务逻辑；返回的数组会自动包装成标准响应
        return ['id' => $id, 'name' => 'Keyboard'];
    }
}

Route::get('/goods/{id}', ShowGoodsController::class);
```

请求 `/goods/1` 直接得到：

```json
{ "code": 0, "message": "ok", "data": { "id": "1", "name": "Keyboard" } }
```

`handle()` 的返回值处理规则：

| 返回值 | 处理方式 |
|---|---|
| 数组 / 对象 / `null` / 标量 | 自动包装为成功响应（`data` 默认 `[]`） |
| `Resp::success()` / `Resp::fail()` 的 `ApiResponse` | 按其中的 code/message/data 渲染 |
| `response()->json()` 等 HTTP 响应 | 原样返回，不做二次包装 |
| `Responsable` 对象 | 调用 `toResponse()` |

抛出的任何异常（含 `ApiException`、校验失败）都会被转成标准错误结构，无需在控制器里 try/catch。

基类还提供了 `success()`、`fail()`、`validate()` 三个辅助方法。参数接收支持：路由参数按名字注入、`Request`、容器里的服务、自动验证的 `FormRequest`，以及提供 `fromRequest(Request)` 静态方法的 DTO。

### 扩展与替换控制器基类

整个基类行为被抽象成一个契约 `ApiControllerContract`（默认实现 `DefaultApiController`），接收、调用、响应都在其中。`ApiController` 只是一层薄壳，`__invoke()` 委托给该契约。

- **扩展某一步**：继承 `DefaultApiController` 覆盖 `resolveInput()` / `callHandle()` / `respond()`，再绑定回契约。
- **整体替换**：实现 `ApiControllerContract::execute()` 并重新绑定，所有业务控制器的基类行为立即改变，路由和 `handle()` 无需改动：

```php
use Biin2013\LaravelApi\Contracts\ApiControllerContract;

app()->bind(ApiControllerContract::class, MyApiController::class);
```

## 错误码

- `0` 成功；api 码复用标准 HTTP 状态码（`400–599`，见 `HttpStatus`）；`1000+` 业务模块按段使用。
- 同一 code 只能注册一次，重复注册会抛 `DuplicateCodeException`。
- 错误消息可被覆盖，无需改 code。

api 预置码：`400`、`401`、`403`、`404`、`405`、`409`、`422`、`429`、`500`，文案由语言包提供（内置 `en` / `zh_CN`）。

```php
use Biin2013\LaravelApi\Error\ErrorCodeRegistry;
use Biin2013\LaravelApi\Support\HttpStatus;

$registry = app(ErrorCodeRegistry::class);
$registry->override(HttpStatus::FORBIDDEN, '没有访问权限');   // 覆盖 api 消息（纯字符串，所有语言一致）
$registry->override(HttpStatus::FORBIDDEN, 'api::errors.403'); // 改为翻译键，跟随当前语言
$registry->register(10001, '订单不存在', 'order');            // 单条注册
$registry->registerMany([                                     // 批量注册：错误码为键，错误消息为值
    10002 => ['en' => 'Order paid', 'zh_CN' => '订单已支付'],
    10003 => 'order::errors.not_found',
], 'order');
$registry->overrideMany([                                     // 批量覆盖已注册码（不改 owner）
    403 => 'api::errors.403',
    10001 => ['en' => 'Order missing', 'zh_CN' => '订单不存在'],
]);
```

`registerMany(array $definitions, string $owner = 'api')` 逐条沿用 `register()` 的校验规则（重复码、保留码 0、模块码段等），且先整体校验再写入：任一条失败时整个批次都不会生效。`overrideMany(array $definitions)` 同样先整体校验（整数键、消息类型、code 已注册）再写入，任一条失败时整个批次都不会生效，且不会改变各 code 的 owner。

### 多语言错误消息

响应中的 `message` 默认通过 Laravel 的翻译器解析，语言直接取当前应用 locale：启动时来自 `config('app.locale')` / `app.fallback_locale`，运行中可用 `App::setLocale()` 切换（例如在自己的中间件里根据请求设置）。无需为本包额外配置语言。

消息定义支持三种写法：

```php
// 1. 翻译键（推荐）：解析当前 locale 的 api 命名空间语言包
$registry->override(10001, 'api::errors.order_not_found');

// 2. 按语言定义：直接给出各语言文案
$registry->override(10001, ['en' => 'Order not found', 'zh_CN' => '订单不存在']);

// 3. 纯字符串：原样返回，兼容旧配置
$registry->override(10001, '订单不存在');
```

```php
App::setLocale('zh_CN');
Resp::fail(403);                       // message: 禁止访问
Resp::success();                       // message: 成功
Resp::fail(10001, 'api::errors.403');  // 显式传翻译键也会解析

App::setLocale('en');
Resp::fail(403);                       // message: Forbidden
```

- 内置语言包：`lang/en/{errors,messages}.php`、`lang/zh_CN/{errors,messages}.php`，分别对应 `api::errors.*` 与 `api::messages.success`。
- 发布后用 `lang/vendor/api/{locale}/errors.php` 和 `messages.php` 覆盖/新增语言，键规则不变。
- `zh-CN` 与 `zh_CN` 可互通；当前语言缺少译文时走 Laravel 的 fallback locale。
- 校验失败（422）的 `data.errors` 由 Laravel 验证器按当前语言生成，本包不做二次翻译。
- 如需关闭翻译解析（返回原始定义），设置 `config('api.localization.enabled')` 为 `false` 或 `API_LOCALIZATION_ENABLED=false`。
- `php artisan api:error-codes` 导出的文案同样按当前 locale 解析。
- 已在 `exception_map` 中映射的异常（如 401/403/404）即使 `APP_DEBUG=true` 也使用本地化文案，不会返回 Laravel 的英文异常原文；只有未映射的异常在 debug 模式才暴露原文。
- 改了 `.env` 的 `APP_LOCALE` 后若启用了配置缓存，需执行 `php artisan config:clear`。若之前发布过 `api-config`，请把其中 `errors` 的旧英文字符串改成 `api::errors.*` 翻译键。

抛业务异常：

```php
use Biin2013\LaravelApi\Error\ApiException;

throw ApiException::of(10001);                                // message 为 null，按 code 查注册表/翻译文件
throw ApiException::of(10001, ['id' => 9], '订单不存在');       // 带 payload 并覆盖文案
throw ApiException::of(10001, message: '订单不存在');           // 仅覆盖文案
```

导出全部错误码：

```bash
php artisan api:error-codes            # 表格
php artisan api:error-codes --format=md
php artisan api:error-codes --format=json
```

所有异常（业务异常、校验失败、认证失败、未知异常）都会被统一 Handler 收敛为标准结构，无需在 Controller 里手动 try/catch。

## 认证（Sanctum）

用户模型需要使用 `Laravel\Sanctum\HasApiTokens` trait。发放 token：

```
POST /auth/token          { email, password }
POST /auth/token/refresh  (Bearer token)
DELETE /auth/token        (Bearer token)
```

这三个端点分别是继承 `ApiController` 的单动作控制器（`IssueTokenController`、`RefreshTokenController`、`RevokeTokenController`），共用抽象基类 `AuthController`（位于 `src/Http/Controllers/`，注入 `TokenServiceInterface`）。

有效时间由 `config/api.php` 的 `auth.token_ttl`（分钟）控制，设为 `null` 表示永不过期。返回值（下列认证消息均为翻译键，随 `app.locale` 切换，英文保持原文，zh_CN 分别为「令牌已签发 / 令牌已刷新 / 令牌已吊销」，凭证错误为「凭证错误」）：

```json
{ "code": 0, "message": "token issued", "data": { "access_token": "...", "token_type": "Bearer", "expires_in": 120 } }
```

保护路由用 `auth:sanctum` 中间件。未认证（中间件拦截或控制器判空）统一返回 `code: 401`（消息 `Unauthenticated`，HTTP 状态仍为 200）。**任何 API 路由（`api` 中间件组、`auth:sanctum`、或 `Accept: application/json`）在缺少/无效 token 时都不会跳转到 `login` 页面**——客户端无需发送 `Accept: application/json` 也能拿到标准 401 信封。`api` 组会在认证前由 `auth.force_json`（默认开启）标记为 JSON 请求，因此即使宿主配置了 `redirectGuestsTo('login')` 却没有 `login` 路由，也不会因解析跳转而抛出 500。不在上述范围内的自定义 API 路径可用 `auth.api_paths` 声明。替换认证实现只需重新绑定 `TokenServiceInterface`。

## API 日志

`api.log` 中间件已自动加入 `api` 中间件组，记录 trace-id、method、path、ip、用户、脱敏后的请求体、业务 code、HTTP 状态、耗时与异常摘要。敏感字段、采样率、排除路径均在 `config/api.php` 的 `log` 段配置。

内置两种存储驱动，由 `log.driver` 切换：

- `database`（默认）：写入 `api_logs` 表，可用 `table` / `connection` 指定。
- `file`：通过 Laravel 日志系统写入，`channel` 指定 Laravel 日志通道（默认 `daily`），`level` 指定 PSR-3 级别（默认 `info`）。每条记录是一行摘要，完整字段作为结构化上下文附带。

**写入默认异步**：`log.async=true` 时，中间件把日志投递到队列任务 `WriteApiLogJob`，不阻塞请求；`log.queue.connection` / `log.queue.name` 可指定队列。设为 `false` 则同步直写。

```php
'log' => [
    'driver' => 'database',
    'channel' => 'daily',
    'async' => true,
    'queue' => ['connection' => null, 'name' => null],
],
```

存储写入抽象为 `ApiLogWriterInterface`（Database/File 实现），写入入口 `ApiLoggerInterface` 由 `QueuedApiLogger`（异步）/ `SyncApiLogger`（同步）适配。实现 `ApiLogWriterInterface` 并重新绑定即可接入其它存储（ELK 等）。记得为队列任务启动 worker：`php artisan queue:work`。

### 日志读取与查询

内置读取能力，可按 **api 名称**、**日期范围**、业务 code、trace_id 过滤并分页。读取实现与写入驱动自动匹配：

- `log.driver=database`：`DatabaseApiLogReader` 查询 `api_logs` 表。
- `log.driver=file`：`FileApiLogReader` 解析 `log.channel` 对应的 Laravel 日志文件（支持 `single` / `daily`），复用相同的过滤、分页和 `findByTrace` 能力。
- 服务：注入 `ApiLogReaderInterface`，调用 `query(ApiLogQuery $query)` 或 `findByTrace($id)`；自定义实现实现该契约后重新绑定即可。
- HTTP 端点：`GET /api_logs`，支持 query 参数 `api`、`date_from`、`date_to`、`code`、`trace_id`、`per_page`、`page`。默认带 `auth:sanctum` 保护，可在 `api.log_read` 配置开关、路径、中间件与分页上限。

```bash
curl -H 'Authorization: Bearer <token>' \
  'http://your-app/api_logs?api=goods&date_from=2026-12-18&date_to=2026-12-19&per_page=20'
```

api 名称取路由名（优先）或 URI 模板（如 `goods/{id}`），由中间件自动记录到日志表的 `api` 字段。已有项目运行 `php artisan migrate` 会通过增量迁移补上该列。

## 模块化（独立 Composer 包）

每个业务是一个独立 Composer 包，通过自身的自动发现 Provider 向 `ModuleManager` 注册。生成骨架：

```bash
php artisan api:module:make Order 10000          # 默认 count=1000：码段 10000–10999
php artisan api:module:make Order 10000 500      # 显式指定码段数量：码段 10000–10499
```

`start` 为必填参数，表示模块错误码的起始编号，必须不低于 `config('api.php')` 中 `error_segments.module_start`（默认 1000）；`count` 可选，表示码段包含的错误码数量，默认为 1000，必须为正整数。命令据此写入模块的 `codeRange()`，结束编号为 `start + count - 1`。

模块实现 `ModuleInterface`，声明 `name()`、`codeRange()`、`register()`、`boot()`。模块之间码段不允许重叠，否则启动即报错。`composer require` 即启用，`composer remove` 即卸载。

模块自己的多语言：骨架默认生成 `lang/{en,zh_CN}/errors.php`，Provider 以模块名（如 `order`）注册翻译命名空间，注册错误码时直接传翻译键即可：

```php
$manager->registerCode($this->name(), 10001, 'order::errors.not_found');
// 或：$manager->registerCode($this->name(), 10001, ['en' => 'Order not found', 'zh_CN' => '订单不存在']);
```

消息会按应用 locale 自动切换；宿主可用 `php artisan vendor:publish --tag=order-translations` 修改文案。详见 `docs/开发使用说明.md` 第 11.7 节。

也可在 `config/api.php` 的 `modules` 数组中直接列出模块类名进行注册。

## 数据导入命令

`php artisan api:data:import {file}` 从单个结构化 PHP 文件导入数据到数据库表：所有配置写在文件的 `config` 键、数据写在 `data` 键；按唯一字段判定插入或更新，支持树形结构、派生字段、删除未命中数据以及不可变字段保护。

### 快速开始

```php
// database/data/categories.php
<?php

return [
    'config' => [
        'table' => 'categories',
        'unique' => ['code'],
        'parent_column' => 'parent_id',
        'level_column' => 'level',
        'path_column' => 'path',
        'sort_column' => 'sort_order',
        'computed' => [
            'slug' => ['slug', '{name}'],
            'path' => ['trim', '{_parent_path}/{code}', '/'],
        ],
    ],
    'data' => [
        ['code' => 'ROOT', 'name' => 'Root', 'children' => [
            ['code' => 'CHILD', 'name' => 'Child'],
        ]],
    ],
];
```

```bash
php artisan api:data:import database/data/categories.php
php artisan api:data:import database/data/categories.php --dry-run -v
```

输出：`Import complete: 2 inserted, 0 updated, 0 deleted.`；追加 `-v` 可查看逐行明细。

### 配置项（全部写在 `config` 键下）

| 键 | 默认值 | 说明 |
| --- | --- | --- |
| `table` | 必填 | 目标表名 |
| `unique` | 必填 | 唯一判定字段（一个或多个） |
| `primary_key` | 自动探测 | 主键列；省略时从数据库索引（`primary`）/自增列/`id` 依次探测，无法唯一确定时报错；默认即不可变字段 |
| `immutable` | `[primary_key]` | 更新时禁止变更的字段；导入值与原值不同即报错回滚 |
| `update` | `null` | 命中已有行时更新的列；`null` = 除唯一与不可变字段外全部列，列列表 = 仅这些列，`[]` = 不更新任何列（仍计为 updated） |
| `delete_missing` | `true` | 删除原表中本次既未插入也未更新的行；可用 `--delete-missing` / `--no-delete-missing` 覆盖 |
| `soft_delete` | 自动探测 | 表存在 `deleted_at` 列时自动软删除；显式 `false` 可强制物理删除，`true` 要求表中存在 `deleted_at` |
| `children_key` | `'children'` | 嵌套子节点键；`null` 关闭树形展开 |
| `parent_column` | `null` | 存放父行主键的列 |
| `parent_key` | `[unique[0]]` | 子行引用父行的字段（可多个） |
| `level_column` / `path_column` / `sort_column` | `null` | 自动注入深度、唯一键路径、同级序号 |
| `computed` | `[]` | 派生字段 |
| `timestamps` | `true` | 按表实际列自动维护 `created_at` / `updated_at`（列不存在则跳过）；设 `false` 关闭 |
| `connection` / `path_separator` / `max_depth` | `null` / `'/'` / `50` | 数据库连接、路径分隔符、最大树深度 |

### 派生字段

`computed` 的键是新增或覆盖的目标列名，值支持四种写法：

| 写法 | 示例 | 说明 |
| --- | --- | --- |
| 占位符模板 | `'{code}-{name}'` | `{field}` 引用原始字段、其他派生字段或层级元数据 |
| 内置解析器 | `['concat', '{code}', '-', '{name}']` | 内置 `concat`、`upper`、`lower`、`slug`、`trim`、`default`、`coalesce`、`int`、`float`、`bool`、`string`、`date`、`explode`、`first`、`replace`、`substr`、`hash`、`json`、`map` |
| 自定义回调 | `fn (array $row, array $meta) => ...` | 支持闭包、`Class::method`、可调用对象，接收完整行与层级元数据 |
| 常量 | `'pending'` | 直接写入固定值 |

派生字段可相互引用（按需解析并检测循环依赖）；层级元数据占位符包括 `{_depth}`、`{_order}`、`{_path}`、`{_parent_path}`、`{_parent_key}`。派生字段本身也可作为唯一字段。

### 唯一字段、更新与删除

- 按 `unique` 匹配已有行：存在即更新，否则插入；**导入数据与表数据完全相同也视为更新**，因此不会被删除选项清理。同一文件内重复的唯一键按出现顺序依次生效。
- `delete_missing` 默认为 `true`：删除原表中未命中的行；删除在全部 upsert 之后于同一事务内执行，存在 `parent_column` 时按子节点先于父节点的顺序删除，避免自引用外键冲突。`--no-delete-missing` 可临时关闭删除。
- 表结构自动适配：主键列省略时自动探测；`created_at` / `updated_at` 仅在表中存在对应列时自动维护；存在 `deleted_at` 列时「删除未命中数据」自动转为软删除（仅处理未删除行，重新出现在导入文件中的软删除行会被恢复并计为 `updated`）。
- `immutable` 默认为探测到的主键字段：更新已有行时不允许更换主键（或其他指定字段）；若导入数据给出不同值则报错并回滚整个事务。这些字段也会从更新列中自动排除。
- 默认在单个数据库事务内执行，任一行出错即整体回滚；`--dry-run` 只统计不写库。

### 树形结构

嵌套数据按深度优先（父先于子）展平。配置 `parent_column` 后自动把父行主键写入该列；若父行不在本次文件中，会按 `parent_key` 对应的唯一字段回查数据库（支持平铺数据通过虚拟字段引用已有父行，如 `parent_key=['parent']` + `unique=['code']`，此时 `parent` 不落库）。`children_key` 可自定义子节点键名，`null` 关闭树形展开；`max_depth` 默认 50，用于防御循环引用。

## 测试

```bash
composer test
```

使用 PHPUnit 12 + Orchestra Testbench。

## License

MIT
