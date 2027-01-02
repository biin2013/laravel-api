# biin2013/laravel-api

一个面向 Laravel 13 的基础 API 开发扩展包。安装后即可获得统一的 JSON/XML 响应、错误码注册表、基于 Sanctum 的 access_token 认证、API 日志和模块化插拔能力。业务项目只需安装本包，然后专注编写业务代码。

## 要求

- PHP 8.5+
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

辅助函数：`api_ok()`、`api_error()`、`api_success()`、`api_fail()`、`api_envelope()`、`api_date_to_string($model, $attribute)`（按模型 `getDateFormat()` 格式化日期字段，空值返回 `null`，非日期字段抛 `InvalidArgumentException`，供 Output DTO 复用）。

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

基类还提供了 `success()`、`fail()` 两个辅助方法。参数接收支持：路由参数按名字注入、`Request`、容器里的服务、自动验证的 `FormRequest`、实现 `InputContract` 的输入 DTO（管道自动校验后注入），以及提供 `fromRequest(Request)` 静态方法的旧式 DTO。

### 扩展与替换控制器基类

整个基类行为被抽象成一个契约 `ApiControllerContract`（默认实现 `DefaultApiController`），接收、调用、响应都在其中。`ApiController` 只是一层薄壳，`__invoke()` 委托给该契约。

- **扩展某一步**：继承 `DefaultApiController` 覆盖 `resolveInput()` / `callHandle()` / `respond()`，再绑定回契约。
- **整体替换**：实现 `ApiControllerContract::execute()` 并重新绑定，所有业务控制器的基类行为立即改变，路由和 `handle()` 无需改动：

```php
use Biin2013\LaravelApi\Contracts\ApiControllerContract;

app()->bind(ApiControllerContract::class, MyApiController::class);
```

## 输入验证层（Validator 与 InputContract）

输入合法性校验从控制器中独立出来，链路为 **Controller → Validator → Input DTO → Service**：

- **Validator** 继承 `Validation\ApiValidator`，声明 `rules()`，可按需覆盖 `prepare()`（归一化，如去空格、空串转 `null`）、`messages()`、`attributes()`。验证器从容器解析，可注入依赖，必须无状态。
- **Input DTO** 实现 `Contracts\InputContract`：`validator()` 指向其验证器，`fromValidated()` 只从**白名单**结果构造只读属性并显式转型。
- 控制器 `handle()` 直接类型提示 DTO，基类流水线自动解析验证器、把**路由参数按路由优先合并**到 `$request->all()`（query + body）后统一校验并注入 DTO；控制器不再出现规则与 `$request->input()` 取参。

```php
final class PlaceOrderValidator extends ApiValidator
{
    protected function rules(array $data): array
    {
        return [
            'id' => ['required', 'integer'],
            'sku' => ['required', 'string'],
            'quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}

final class PlaceOrderInput implements InputContract
{
    public function __construct(
        public readonly string $sku,
        public readonly int $quantity,
    ) {}

    public static function validator(): string { return PlaceOrderValidator::class; }

    public static function fromValidated(array $validated): static
    {
        return new static(sku: (string) $validated['sku'], quantity: (int) $validated['quantity']);
    }
}

final class PlaceOrderController extends ApiController
{
    public function __construct(protected OrderService $orders) {}

    public function handle(PlaceOrderInput $input): ApiResponse
    {
        return $this->success($this->orders->place($input));
    }
}
```

约定与边界：

- **只传验证过的字段**：`validate()` 返回规则中声明的键（白名单），嵌套数组须用 `array:key1,key2` 或 `*.` 收窄。
- **路由参数统一校验、路由优先**：管道以 `路由参数 + $request->all()` 合并为同一校验数据，同名键**路由参数覆盖请求体/查询串**（请求体无法伪造或清空路径标识，如 `{id}`）；在 `rules()` 中声明即可像普通字段一样校验并进入 DTO，未声明的路由参数仍可按参数名注入（如 `handle(string $id, PlaceOrderInput $input)`）。
- **校验与业务规则分工**：验证层只做输入合法性（必填/类型/格式/长度），失败抛 `ValidationException`，收敛为 `code: 422` 与 `data.errors`；依赖业务状态的规则仍在 Service 抛 `ApiException`。
- **配置错误不静默**：声明的验证器不存在或未实现 `InputValidatorContract` 时抛 `LogicException`（`code: 500`），不会回退旧路径。
- **兼容**：`FormRequest` 与未实现 `InputContract` 的 `fromRequest()` DTO 继续可用；`InputContract` 判断优先于 `fromRequest()`。内置验证器示例见 `Auth\Validators\{SendSmsCodeValidator, WechatQrStatusValidator, IssueTokenValidator}`（`IssueTokenValidator` 按登录方式动态取规则）。

可用 `php artisan api:make-service Order\PlaceOrder` 生成服务、输入 DTO、验证器与两份单元测试骨架。

## 业务服务基类

业务服务继承 `ApiService`，只关注业务逻辑；失败抛出与事务能力由基类统一提供：

```php
use Biin2013\LaravelApi\Services\ApiService;

final class PlaceOrderService extends ApiService
{
    public function __invoke(PlaceOrderInput $input): array
    {
        if ($input->quantity <= 0) {
            $this->fail(10001);            // message 从错误码注册表解析
        }

        return $this->transaction(function () use ($input) {
            // ...
            return ['id' => 1];
        });
    }
}
```

`ApiService` 提供 `fail()`、`notFound()`、`transaction()` 三个 protected 辅助方法，并内置 `Macroable`：模块可在启动时注册宏，为所有服务基类新增方法，无需逐个服务引用 Trait：

```php
use Biin2013\LaravelApi\Services\ApiService;

ApiService::macro('findOrFail', function (string $model, mixed $id): mixed {
    return $model::query()->find($id) ?? $this->notFound(); // 闭包绑定到服务实例，可用 protected 辅助方法
});
```

可用 `php artisan api:make-service Order\PlaceOrder` 生成服务、输入 DTO、验证器与单元测试骨架（见「输入验证层」）。

## 模型基类

业务模型继承 `ApiModel`（Eloquent 模型基类），默认开放批量赋值（`$guarded = []`），需要收紧时在子类覆盖 `$guarded` 或声明 `$fillable`：

```php
use Biin2013\LaravelApi\Models\ApiModel;

final class Order extends ApiModel
{
    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }
}
```

`ApiModel` 同样内置 `Macroable`，支持实例宏与静态宏，并保留 Eloquent 原有的动态调用（查询转发、关联、作用域）：

```php
ApiModel::macro('isPaid', function (): bool {
    return $this->getAttribute('paid_at') !== null;
});

ApiModel::macro('paid', function () {
    return static::query()->whereNotNull('paid_at');
});

$order->isPaid();       // 实例宏
Order::paid()->get();   // 静态宏；非宏调用仍走 Eloquent
```

> 宏是进程级全局注册：宏名需避免冲突；宏不会出现在 IDE/静态分析的类方法中（可在业务类用 `@method` 声明）；测试中可调用 `ApiService::flushMacros()` / `ApiModel::flushMacros()` 清理。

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

#### 按请求指定语言（语言协商）

除手动 `App::setLocale()` 外，本包内置了请求级语言协商中间件 `SetLocale`（默认开启，`api.localization.negotiate`），会在 `api` 中间件组内、任何响应构建之前，根据客户端偏好调用 `App::setLocale()`，使该请求的**所有** message（成功、业务错误、401/404 等）都按目标语言输出：

```http
GET /system/config HTTP/1.1
Accept-Language: zh-CN,zh;q=0.9,en;q=0.8
```

```json
{ "code": 0, "message": "系统配置", "data": [] }
```

语言来源（`api.localization.source`，默认 `accept`）：

| source | 行为 |
|--------|------|
| `accept` | 按 `Accept-Language` 头解析（REST 标准，默认） |
| `param`  | 按查询参数（`api.localization.param`，默认 `lang`），如 `?lang=zh_CN` |
| `header` | 按请求头（`api.localization.header`，默认 `X-Locale`） |
| `mixed`  | 显式值（`param` → `header`）优先，其次 `Accept-Language` |

只有 `api.localization.supported_locales`（默认 `['en', 'zh_CN']`）白名单内的语言会被接受，`zh-CN` / `zh_CN` 等连字符、大小写变体自动归一化；不支持的、缺省的语言被静默忽略并回退到 `app.locale`，**不会抛错**。相关配置项：

- `api.localization.negotiate`（`API_LOCALIZATION_NEGOTIATE`）：是否启用按请求协商，关闭后消息语言仅由应用自身 locale 决定。
- `api.localization.supported_locales`：允许客户端请求的语言白名单。
- `api.localization.source` / `param` / `header`：语言来源及取值位置。

语言在响应结束后（`terminate`）自动还原为请求前的值，因此运行在 Swoole / RoadRunner / Octane 等长驻进程时，客户端语言也不会串到下一个请求。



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
- `php artisan api:error-code-list` 导出的文案同样按当前 locale 解析。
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
php artisan api:error-code-list            # 表格
php artisan api:error-code-list --format=md
php artisan api:error-code-list --format=json
```

所有异常（业务异常、校验失败、认证失败、未知异常）都会被统一 Handler 收敛为标准结构，无需在 Controller 里手动 try/catch。

## 认证（Sanctum + 多方式登录）

用户模型需要使用 `Laravel\Sanctum\HasApiTokens` trait。端点：

```
POST /auth/token              默认密码登录 { username, password }
POST /auth/token/{method}     指定登录方式，如 /auth/token/sms
POST /auth/token              { method: "sms", ... }   （字段名由 auth.method_field 配置）
POST /auth/sms/code           请求短信验证码 { phone }（由 auth.routes.sms_code 开关，默认关闭）
POST /auth/token/refresh      (Bearer token)
DELETE /auth/token            (Bearer token)
```

`IssueTokenController` 根据请求中的方式名（路由参数 `{method}` 优先，其次 `auth.method_field` 字段，默认 `method`）从 `LoginMethodManager` 选取 `LoginMethodInterface` 实现：先执行该方式自定义的 `rules()` 校验，再调用 `authenticate()` 换取用户，最后统一通过 `TokenServiceInterface` 签发 Sanctum token。未指定方式时使用 `auth.default_method`（默认 `password`，即原有的 `Auth::attempt()` 行为），旧客户端无需改动。

返回值（下列认证消息均为翻译键，随 `app.locale` 切换，英文保持原文，zh_CN 分别为「令牌已签发 / 令牌已刷新 / 令牌已吊销」，凭证错误为「凭证错误」）：

```json
{ "code": 0, "message": "token issued", "data": { "access_token": "...", "token_type": "Bearer", "expires_in": 120 } }
```

有效时间由 `config/api.php` 的 `auth.token_ttl`（分钟）控制，设为 `null` 表示永不过期。未知或被禁用的登录方式返回 `code: 400`（`api::messages.unsupported_login_method`），`authenticate()` 返回 `null` 返回 `code: 401`；方式实现也可抛 `ApiException` 返回自己的业务码（如验证码过期）。

### 扩展与切换登录方式

优先级为 **内置 `password` < `config/api.php` 的 `auth.methods` < 业务模块**，后者可覆盖前者实现切换。

方式一：配置绑定（可用 `API_LOGIN_METHOD=sms` 切换默认方式）：

```php
// config/api.php
'auth' => [
    'method_field' => 'method',
    'default_method' => env('API_LOGIN_METHOD', 'password'),
    'methods' => [
        'password' => App\Auth\PasswordLoginMethod::class,
        'sms' => App\Auth\SmsLoginMethod::class,
        'wechat_qr' => App\Auth\WechatQrLoginMethod::class,
    ],
    'allowed_methods' => null, // 如 ['sms', 'wechat_qr'] 可禁用密码登录
],
```

方式二：业务模块实现 `LoginMethodProviderInterface`（或调用 `ModuleManager::registerLoginMethod()`）：

```php
use Biin2013\LaravelApi\Auth\LoginMethods\AbstractLoginMethod;
use Biin2013\LaravelApi\Contracts\LoginMethodProviderInterface;
use Biin2013\LaravelApi\Contracts\ModuleInterface;
use Biin2013\LaravelApi\Module\ModuleManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

class SmsLoginMethod extends AbstractLoginMethod
{
    public function name(): string { return 'sms'; }

    public function rules(): array
    {
        return ['phone' => ['required'], 'code' => ['required', 'digits:6']];
    }

    public function authenticate(Request $request): ?Authenticatable
    {
        // 校验短信验证码并返回用户；失败返回 null（401）或抛 ApiException（自定义业务码）
        return $this->verifySmsCode($request->input('phone'), $request->input('code'));
    }
}

class AuthModule implements ModuleInterface, LoginMethodProviderInterface
{
    public function name(): string { return 'auth'; }
    public function codeRange(): array { return ['start' => 20000, 'end' => 20999]; }
    public function register(ModuleManager $manager): void {}
    public function boot(ModuleManager $manager): void {}

    public function loginMethods(): array
    {
        return [
            'sms' => SmsLoginMethod::class,
            'wechat_qr' => WechatQrLoginMethod::class,  // 第三方 OAuth 同理
            'password' => CustomPasswordLoginMethod::class, // 同名即切换内置实现
        ];
    }
}
```

登录方式只需返回 `Authenticatable`，本包负责签发/刷新/吊销 token，因此微信扫码、手机验证码、第三方 OAuth 等均可按相同契约接入；扫码类业务可先用自有端点下发二维码/票据，再由 `/auth/token` 用扫码结果换取 token。模块也可通过 `app(LoginMethodManager::class)->setDefault('sms')` 切换默认方式。

### 内置短信验证码登录

本包内置了 `SmsLoginMethod`（方法名 `sms`）与配套的 `SmsCodeService`，覆盖验证码生成、存储、单次消费、有效期与防重发（cooldown）。**短信发送本身不内置任何服务商 SDK**——它通过 `SmsSenderInterface` 抽象，宿主应用需绑定一个真实发送实现（推荐 `overtrue/easy-sms`，已列在 `composer.json` 的 `suggest`）。未绑定时使用 `NullSmsSender` 占位，调用发送会抛出明确异常。

安全设计：

- **验证码只存哈希**：明文验证码仅在生成与发送阶段存在，落库/落缓存的是单向哈希（SHA-256），比对用 `hash_equals` 常量时间比较。
- **短信序列号（serial）**：每次下发生成一个随机 `serial` 返回给客户端；验证时客户端提交 `{ serial, code }`，服务端凭序列号定位记录再比对哈希，而非按手机号枚举查找。
- **存储驱动可配置**：`api.auth.sms.driver` 支持 `database`（默认，`SmsCode` 表）与 `cache`（Laravel 缓存），两者实现 `SmsCodeStoreInterface`，宿主也可绑定自定义存储。

启用步骤：

1. 安装短信库并绑定发送实现：

```php
composer require overtrue/easy-sms

// AppServiceProvider::register()
use Biin2013\LaravelApi\Contracts\SmsSenderInterface;
use App\Support\EasySmsSender; // 你的实现，内部调用 easy-sms
$this->app->bind(SmsSenderInterface::class, EasySmsSender::class);
```

2. 发布并执行迁移创建验证码表（仅 `driver=database` 需要，表名由 `api.auth.sms.table` 配置）：

```bash
php artisan vendor:publish --tag=api-migrations
php artisan migrate
```

3. 在配置中启用短信登录方式与验证码下发端点：

```php
// config/api.php
'auth' => [
    'routes' => ['sms_code' => true],       // 开启 POST /auth/sms/code
    'methods' => [
        'password' => \Biin2013\LaravelApi\Auth\LoginMethods\PasswordLoginMethod::class,
    ],
    // 'default_method' => env('API_LOGIN_METHOD', 'sms'), // 可选：切换默认方式
    'sms' => [
        'enabled'      => true,      // 短信登录总开关（关闭则 /auth/token/sms 返回 400，下发端点也不加载）
        'phone_field'  => 'phone',   // 手机号字段名
        'purpose'      => 'login',   // 验证码用途标识
        'length'       => 6,         // 验证码位数
        'numeric'      => true,      // 是否纯数字
        'ttl'          => 5,         // 有效期（分钟）
        'cooldown'     => 60,        // 重发间隔（秒）
        'driver'       => 'database',// 存储驱动：database / cache
        'table'        => 'sms_codes',
        'cache_store'  => null,
        'cache_prefix' => 'sms_code',
    ],
],
```

`auth.sms.enabled` 是短信登录的**总开关**：设为 `true` 时自动注册 `SmsLoginMethod` 并加载下发端点（无需再往 `auth.methods` 里手动加 `sms`）；设为 `false`（默认）时，`POST /auth/token/sms` 返回 `code: 400`（`unsupported_login_method`），`POST /auth/sms/code` 端点也不加载。可在运行时翻转该配置即时开关短信登录，而不用改代码。

调用流程：客户端先 `POST /auth/sms/code` 下发验证码，响应 `data.serial` 返回序列号；再用 `POST /auth/token/sms`（或 `{ method: "sms" }`）提交 `{ phone, serial, code }` 换取 token。验证码校验通过后，`SmsLoginMethod` 通过默认 guard 的 user provider（`retrieveByCredentials`）按 `phone_field` 字段解析用户。验证码错误/序列号不存在/手机号不匹配返回 `code: 422`（消息 `sms_code_invalid`），过期返回 `sms_code_expired`，重发过快返回 `code: 429`（`sms_code_too_soon`）。

### 内置微信扫码登录

本包内置了 `WechatQrLoginMethod`（方法名 `wechat_qr`）与配套的 `WechatQrService`，覆盖票据（scene id）生成、状态流转（待扫 / 已扫 / 已确认）、有效期与单次消费。**二维码生成与扫码结果查询不内置任何微信 SDK**——它通过 `WechatQrProviderInterface` 抽象，宿主应用需绑定真实实现（推荐 `overtrue/wechat`，即 easywechat）。未绑定时使用 `NullWechatQrProvider` 占位，调用会抛出明确异常。

两段式（三段端点）流程：

1. `POST /auth/wechat/qr` — 生成票据并返回二维码内容 `{ scene_id, url, expires_in }`
2. `POST /auth/wechat/qr/status` — 轮询扫码状态 `{ scene_id, status }`（`pending` / `scanned` / `confirmed`）
3. `POST /auth/token/wechat_qr` — 用户确认后凭 `scene_id` 换取 token

启用步骤：

1. 安装微信库并绑定 Provider 实现：

```php
composer require overtrue/wechat

// AppServiceProvider::register()
use Biin2013\LaravelApi\Contracts\WechatQrProviderInterface;
use App\Support\EasyWechatQrProvider; // 你的实现，内部调用 easywechat
$this->app->bind(WechatQrProviderInterface::class, EasyWechatQrProvider::class);
```

2. 发布并执行迁移创建票据表（仅 `driver=database` 需要，表名由 `api.auth.wechat_qr.table` 配置）：

```bash
php artisan vendor:publish --tag=api-migrations
php artisan migrate
```

3. 在配置中启用微信扫码登录方式与二维码端点：

```php
// config/api.php
'auth' => [
    'routes' => ['wechat_qr' => true],   // 开启 POST /auth/wechat/qr 与 /auth/wechat/qr/status
    'methods' => [
        'password' => \Biin2013\LaravelApi\Auth\LoginMethods\PasswordLoginMethod::class,
    ],
    'wechat_qr' => [
        'enabled'      => true,             // 微信扫码登录总开关（关闭则 /auth/token/wechat_qr 返回 400，二维码端点也不加载）
        'openid_field' => 'wechat_openid',  // 用户表中存微信 openid 的字段名
        'ttl'          => 300,              // 票据有效期（秒）
        'driver'       => 'database',       // 存储驱动：database / cache
        'table'        => 'wechat_qr_tickets',
        'cache_store'  => null,
        'cache_prefix' => 'wechat_qr_ticket',
    ],
],
```

`auth.wechat_qr.enabled` 是微信扫码登录的**总开关**：设为 `true` 时自动注册 `WechatQrLoginMethod` 并加载二维码/状态端点（无需再往 `auth.methods` 里手动加 `wechat_qr`）；设为 `false`（默认）时，`POST /auth/token/wechat_qr` 返回 `code: 400`，二维码端点也不加载。可在运行时翻转该配置即时开关扫码登录。

`WechatQrLoginMethod::authenticate()` 会先向微信同步一次扫码状态（即使用户跳过了状态轮询直接换 token 也能命中刚完成的扫码），再通过默认 guard 的 user provider（`retrieveByCredentials`）按 `openid_field` 字段查找用户。票据无效返回 `code: 422`（`wechat_qr_invalid`），过期返回 `wechat_qr_expired`，尚未确认返回 `wechat_qr_not_confirmed`。宿主 `User` 模型需提供按 openid 检索的能力（如 `wechat_openid` 字段唯一）。

保护路由用 `auth:sanctum` 中间件。未认证（中间件拦截或控制器判空）统一返回 `code: 401`（消息 `Unauthenticated`，HTTP 状态仍为 200）。**任何 API 路由（`api` 中间件组、`auth:sanctum`、或 `Accept: application/json`）在缺少/无效 token 时都不会跳转到 `login` 页面**——客户端无需发送 `Accept: application/json` 也能拿到标准 401 信封。`api` 组会在认证前由 `auth.force_json`（默认开启）标记为 JSON 请求，因此即使宿主配置了 `redirectGuestsTo('login')` 却没有 `login` 路由，也不会因解析跳转而抛出 500。不在上述范围内的自定义 API 路径可用 `auth.api_paths` 声明。替换 token 签发实现只需重新绑定 `TokenServiceInterface`。

## 默认管理员

系统默认管理员的用户名由 `config/api.php` 的 `admin` 段配置，默认 `admin`；密码不写入配置，由命令每次随机生成。配置可用环境变量覆盖：

```dotenv
API_ADMIN_USERNAME=admin
API_ADMIN_NAME=Administrator
API_ADMIN_EMAIL=
```

管理员身份不落库，由配置中的用户名派生：`users` 表的 `username` 唯一，用户名与 `api.admin.username` 精确相等（区分大小写）的用户即为管理员。在宿主 `User` 模型引入 `Biin2013\LaravelApi\Concerns\UseAdmin` trait 后即可使用 `isAdmin()`：

```php
use Biin2013\LaravelApi\Concerns\UseAdmin;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, UseAdmin;
}

$user->isAdmin(); // bool
```

创建管理员或更新已有账号密码（用户模型取自 `auth.providers.users.model`）：

```bash
php artisan api:user-admin            # 账号不存在时创建；已存在则报错
php artisan api:user-admin -p         # 更新已存在账号的密码
```

命令行为：

- 账号不存在：按配置创建 `username`、`name`、`email`，并写入随机生成的 8 位密码（字母与数字）哈希；命令行输出 `Password: xxxxxxxx`，数据库仅保存哈希。
- 账号已存在且未传 `-p`：报错 `User [admin] already exists. Use -p to update its password.` 并返回失败；若账号已被软删除，报错 `User [admin] already exists but has been deleted. ...`。
- 传入 `-p`（`--update-password`）：仅更新已存在账号的密码，不改动其他字段；若账号已被软删除，仍会更新密码并提示 `Password updated successfully, but the user [admin] has been deleted.`。
- 模型声明 `hashed` cast 时交由 cast 处理密码，不会双重哈希。
- 请在开放公开注册前执行该命令，避免管理员用户名被他人先注册；修改 `api.admin.username` 后需重新执行命令创建新账号（并获取新密码），旧账号立即失去管理员身份。使用 `config:cache` 时修改 `.env` 后需刷新配置缓存。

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

## 模型缓存（不常更新的表）

对配置表、单位表、字典等「不常更新」的表，提供集合快照缓存：缓存类继承 `BaseCache`，Model 挂 `UseInvalidatesCache` Trait，增删改自动失效、读取由业务显式调用。

缓存 KEY 结构为 `{namespace}_{类标识}_{键名}`，其中：

- `namespace` 来自 `api.cache.namespace`（默认空），隔离本包与宿主应用的缓存；
- `类标识` 由缓存子类的完整类名自动推导（去掉 `api.cache.root_model` 前缀、`\` 转 `_`、统一转小写），因此不同子类前缀天然唯一，无需注册表或运行时校验。

### 快速开始

```php
use Biin2013\LaravelApi\Support\BaseCache;

final class UnitCache extends BaseCache
{
    // 该类所有缓存 KEY 集中声明在这里，flush() 据此逐个清除
    public const CACHE_KEYS = [
        'all'    => 'all_units',    // 全部单位
        'active' => 'active_units', // 启用单位
    ];
}
```

```php
use Biin2013\LaravelApi\Concerns\UseInvalidatesCache;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use UseInvalidatesCache;

    // 指定该模型对应的缓存类，增删改时自动清空其全部缓存
    protected const CACHE_CLASS = UnitCache::class;
}
```

### 使用

读取由业务模块显式调用（KEY 前缀由基类自动拼接，只传键名）：

```php
$cache = app(UnitCache::class);

$units = $cache->remember('all_units', fn () => Unit::query()->get());
$active = $cache->get('active_units');
$cache->put('active_units', $list);
$cache->forget('all_units');   // 清除单个 KEY
$cache->flush();               // 清除该类全部 KEY
```

写入无需手动失效：任何 `create` / `update` / `delete` / `save` 都会通过模型的 `saved` / `deleted` 事件自动调用 `UnitCache::flush()`，业务代码零缓存维护成本。

### 配置项

```php
'cache' => [
    'enabled'     => true,   // 总开关，false 时直连数据库
    'store'       => null,   // 缓存 store，null 用默认
    'namespace'   => '',     // 全局命名空间
    'root_model'  => '',     // 类标识去根命名空间基准
    'default_ttl' => null,   // 默认 TTL（秒），null = 永久（靠 flush 失效）
],
```

`BaseCache` 提供 `get` / `put` / `remember` / `forget` / `flush` 五个方法；`flush()` 遍历 `CACHE_KEYS` 逐个 `forget` 并返回清除数量。缓存内容为「固定维度集合快照」，适合全表 / 固定查询结果；按主键逐条缓存的场景不适用（其 KEY 是动态的，无法靠遍历常量清除）。

### 命令行清除缓存

`php artisan api:cache-clear` 用于清除指定缓存类的缓存：

```bash
php artisan api:cache-clear 'App\Caches\UnitCache'                  # 清除该类全部 KEY（flush）
php artisan api:cache-clear 'App\Caches\UnitCache' --key=all_units  # 只清除单个 KEY（forget）
```

- `class` 为必填参数，必须是某个 `BaseCache` 子类的完整类名。
- `--key` 传入的是 `CACHE_KEYS` 中声明的**键名**（其 value，如 `all_units`），而非拼接后的完整 KEY；不传则清除该类全部 KEY。
- 清除操作不受 `api.cache.enabled` 开关限制：即使缓存已关闭，也能清掉历史残留的 KEY（`forget` / `flush` 始终生效，只有 `get` / `put` / `remember` 受该开关约束）。

## 模块化（独立 Composer 包）

每个业务是一个独立 Composer 包，通过自身的自动发现 Provider 向 `ModuleManager` 注册。生成骨架：

```bash
php artisan api:make-module Order 10000          # 默认 count=1000：码段 10000–10999
php artisan api:make-module Order 10000 500      # 显式指定码段数量：码段 10000–10499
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

`php artisan api:import-data {file}` 从单个结构化 PHP 文件导入数据到数据库表：所有配置写在文件的 `config` 键、数据写在 `data` 键；按唯一字段判定插入或更新，支持树形结构、派生字段、删除未命中数据以及不可变字段保护。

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
php artisan api:import-data database/data/categories.php
php artisan api:import-data database/data/categories.php --dry-run -v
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
