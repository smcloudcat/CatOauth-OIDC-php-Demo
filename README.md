# OIDC 用户登录系统

一个基于PHP实现的标准OpenID Connect (OIDC) 协议用户登录系统，支持通过Well-Known URL动态获取配置信息，并展示获取到的用户信息。该示例主要用于对接[CatOauth](https://oauth.lwcat.cn/)，但其他符合标准OIDC协议的也是可以对接的

## 功能特性

- ✅ 标准OIDC授权码流程
- ✅ 通过Well-Known URL动态获取OIDC配置
- ✅ 配置缓存机制，提高性能
- ✅ CSRF防护（state参数验证）
- ✅ 重放攻击防护（nonce参数）
- ✅ 获取Access Token和ID Token
- ✅ 获取用户详细信息
- ✅ 美观的用户界面
- ✅ 完整的登录/注销流程
- ✅ 详细的错误日志记录
- ✅ 日志查看界面

## 文件结构

```
OIDC/
├── config.php      # 配置文件
├── OIDCConfig.php  # OIDC配置获取类
├── Logger.php      # 日志记录类
├── login.php       # 登录页面
├── callback.php    # OIDC回调处理
├── profile.php     # 用户信息展示页面
├── logout.php      # 注销页面
├── view_logs.php   # 日志查看页面
├── cache/          # 配置缓存目录（自动创建）
├── logs/           # 日志目录（自动创建）
└── README.md       # 说明文档
```

## 快速开始

### 1. 环境要求

- PHP 7.4 或更高版本
- 启用 cURL 扩展
- 启用 session 扩展
- cache目录需要写入权限
- logs目录需要写入权限

### 2. 配置应用

编辑 [`config.php`](config.php:1) 文件，填入您的OIDC提供商配置：

```php
'oidc' => [
    // Issuer URL（OIDC提供商的根URL）
    // 系统会自动从 {issuer}/.well-known/openid-configuration 获取配置
    'issuer' => 'https://oauth.lwcat.cn',
    
    // 客户端ID（在OIDC提供商处注册应用后获得，CatOauth可以随便填，显示授权的应用名称）
    'client_id' => 'YOUR_CLIENT_ID_HERE',
    
    // 客户端密钥（在OIDC提供商处注册应用后获得，CatOauth可以随便填）
    'client_secret' => 'YOUR_CLIENT_SECRET_HERE',
    
    // 回调地址（必须与在OIDC提供商处注册的回调地址一致）
    'redirect_uri' => 'http://localhost:8000/callback.php',
    
    // 作用域（openid是必须的）
    'scope' => 'openid profile email',
    
    // 是否使用配置缓存（默认开启，可提高性能）
    'use_cache' => true,
    
    // 配置缓存有效期（秒）
    'cache_ttl' => 3600,
],
```

### 3. 启动服务器

使用PHP内置服务器：

```bash
php -S localhost:8000
```

或使用其他Web服务器（Apache、Nginx等）。

### 4. 访问应用

打开浏览器访问：`http://localhost:8000/login.php`

## 使用流程

1. **登录**：访问 [`login.php`](login.php:1)，系统自动从Well-Known URL获取OIDC配置
2. **授权**：点击"使用OIDC登录"按钮，跳转到OIDC提供商进行身份验证和授权
3. **回调**：授权成功后回调到 [`callback.php`](callback.php:1)
4. **获取信息**：系统自动获取Access Token和用户信息
5. **展示信息**：跳转到 [`profile.php`](profile.php:1)展示用户详细信息
6. **注销**：点击"退出登录"清除会话

## 日志功能

系统提供详细的日志记录功能，帮助您排查问题。

### 日志级别

- **INFO** - 一般信息（如配置获取成功、用户信息获取等）
- **WARNING** - 警告信息（如用户信息获取失败但不影响主要流程）
- **ERROR** - 错误信息（如配置获取失败、Token获取失败等）
- **DEBUG** - 调试信息（如HTTP请求/响应详情）

### 查看日志

访问 [`view_logs.php`](view_logs.php:1) 查看日志，页面提供：

- 日志统计（错误、警告、信息、调试数量）
- 最近日志内容（可调整显示行数）
- 清空日志功能
- 常见问题排查指南

### 日志文件位置

日志文件存储在 `logs/` 目录下，文件名格式为 `oidc_YYYY-MM-DD.log`。

### 日志内容示例

```
[2026-01-19 14:30:00] [INFO] === Login Page Access ===
[2026-01-19 14:30:00] [INFO] Session check | Context: {"has_user":false,"has_oidc_config":false}
[2026-01-19 14:30:01] [INFO] OIDC Discovery Config fetched successfully | Context: {"issuer":"https://accounts.google.com","authorization_endpoint":"https://accounts.google.com/o/oauth2/v2/auth","token_endpoint":"https://oauth2.googleapis.com/token","userinfo_endpoint":"https://www.googleapis.com/oauth2/v3/userinfo"}
[2026-01-19 14:30:01] [INFO] Authorization URL generated | Context: {"auth_url":"https://accounts.google.com/o/oauth2/v2/auth?response_type=code&client_id=...","params":{...}}
```

## 错误排查

### HTTP 401 错误

**原因**：客户端ID或密钥不正确

**解决方法**：
1. 检查 [`config.php`](config.php:1) 中的 `client_id` 和 `client_secret` 是否正确
2. 确认在OIDC提供商处注册的应用信息
3. 查看日志获取详细的错误信息

### HTTP 400 错误

**原因**：redirect_uri不匹配

**解决方法**：
1. 检查 [`config.php`](config.php:1) 中的 `redirect_uri` 是否与OIDC提供商注册的地址完全一致
2. 注意协议（http/https）、端口、路径等细节

### State参数验证失败

**原因**：会话过期或CSRF攻击

**解决方法**：
1. 清除浏览器cookie和会话
2. 重新登录
3. 检查session配置

### 配置获取失败

**原因**：issuer URL不正确或网络问题

**解决方法**：
1. 检查 [`config.php`](config.php:1) 中的 `issuer` URL是否正确
2. 确认网络连接正常
3. 检查OIDC提供商是否支持Discovery机制
4. 访问 `{issuer}/.well-known/openid-configuration` 验证端点是否可访问

## Well-Known URL

本系统使用OIDC标准的Discovery机制，通过访问 `{issuer}/.well-known/openid-configuration` 自动获取提供商的配置信息，包括：

- `authorization_endpoint` - 授权端点
- `token_endpoint` - Token端点
- `userinfo_endpoint` - 用户信息端点
- `jwks_uri` - JWKS端点（用于验证ID Token）
- `end_session_endpoint` - 注销端点（可选）


## 获取的用户信息

系统会获取以下标准OIDC声明（Claims）：

| 声明 | 说明 |
|------|------|
| `sub` | 用户唯一标识符 |
| `name` | 用户全名 |
| `given_name` | 名 |
| `family_name` | 姓 |
| `nickname` | 昵称 |
| `preferred_username` | 首选用户名 |
| `email` | 电子邮箱 |
| `email_verified` | 邮箱是否已验证 |
| `picture` | 头像URL |
| `locale` | 语言/地区 |
| `updated_at` | 最后更新时间 |

不同OIDC提供商可能返回额外的自定义声明。

## 配置缓存

系统会自动缓存从Well-Known URL获取的配置信息，默认缓存时间为1小时。缓存文件存储在 `cache/` 目录下。

### 清除缓存

如需强制刷新配置，可以删除 `cache/` 目录下的缓存文件，或在代码中调用：

```php
$oidcConfig->clearCache();
```

## 安全特性

### CSRF防护

使用`state`参数防止跨站请求伪造攻击：

```php
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;
```

### 重放攻击防护

使用`nonce`参数防止重放攻击：

```php
$nonce = bin2hex(random_bytes(16));
$_SESSION['oauth_nonce'] = $nonce;
```

### 会话管理

- 使用PHP原生session机制
- 自动清理临时会话数据
- 完整的注销功能

## 常见问题

### Q: 如何修改回调地址？

A: 修改 [`config.php`](config.php:1) 中的 `redirect_uri`，并确保在OIDC提供商处也更新了相同的地址。

### Q: 如何获取更多用户信息？

A: 修改 [`config.php`](config.php:1) 中的 `scope` 参数，添加更多权限范围，例如：
```php
'scope' => 'openid profile email phone address',
```

### Q: 如何在生产环境部署？

A: 
1. 使用HTTPS
2. 修改 `redirect_uri` 为生产环境地址
3. 配置适当的session存储
4. 添加日志记录
5. 实施额外的安全措施
6. 确保 `cache/` 和 `logs/` 目录有正确的权限
7. 定期清理日志文件

### Q: 支持哪些OIDC提供商？

A: 支持所有符合OIDC标准的提供商，包括：
- [CatOauth](https://oauth.lwcat.cn/)
- Google
- Microsoft Azure AD
- Keycloak
- Auth0
- Okta
- 以及其他自定义OIDC服务器

### Q: Well-Known URL请求失败怎么办？

A: 
1. 检查 `issuer` URL是否正确
2. 确认网络连接正常
3. 检查OIDC提供商是否支持Discovery机制
4. 查看日志获取详细信息

### Q: 如何禁用配置缓存？

A: 在 [`config.php`](config.php:1) 中设置：
```php
'use_cache' => false,
```

### Q: 如何禁用日志记录？

A: 在 [`Logger.php`](Logger.php:1) 中修改构造函数参数：
```php
$logger = new Logger(null, false);  // 第二个参数设为false
```

## 技术栈

- **后端**: PHP
- **协议**: OpenID Connect 1.0 / OAuth 2.0
- **Discovery**: Well-Known URL
- **HTTP客户端**: cURL
- **会话管理**: PHP Session
- **配置缓存**: 文件系统
- **日志系统**: 文件系统

## OIDCConfig 类说明

[`OIDCConfig.php`](OIDCConfig.php:1) 提供了完整的OIDC配置管理功能：

### 主要方法

| 方法 | 说明 |
|------|------|
| `fetchDiscoveryConfig($useCache)` | 从Well-Known URL获取配置 |
| `getAuthorizationEndpoint()` | 获取授权端点 |
| `getTokenEndpoint()` | 获取Token端点 |
| `getUserinfoEndpoint()` | 获取用户信息端点 |
| `getJwksUri()` | 获取JWKS端点 |
| `getEndSessionEndpoint()` | 获取注销端点 |
| `clearCache()` | 清除配置缓存 |

## Logger 类说明

[`Logger.php`](Logger.php:1) 提供了完整的日志记录功能：

### 主要方法

| 方法 | 说明 |
|------|------|
| `info($message, $context)` | 记录信息日志 |
| `warning($message, $context)` | 记录警告日志 |
| `error($message, $context)` | 记录错误日志 |
| `debug($message, $context)` | 记录调试日志 |
| `logHttpRequest($url, $method, $headers, $body)` | 记录HTTP请求 |
| `logHttpResponse($httpCode, $response, $curlInfo)` | 记录HTTP响应 |
| `logOidcConfig($config)` | 记录OIDC配置 |
| `logUserInfo($userInfo)` | 记录用户信息 |
| `logTokenInfo($tokenData)` | 记录Token信息 |
| `clear()` | 清空日志文件 |
| `readRecent($lines)` | 读取最近的日志 |

## 单文件 SDK 示例（sdk/php_demo.php）

[`sdk/php_demo.php`](sdk/php_demo.php) 是一个单文件对接示例，演示：

- PKCE（S256）生成与校验
- 授权码流程（state 防 CSRF）
- 授权码换令牌（公共客户端，无 client_secret）
- 获取 `/oidc/userinfo` 与 `/api/me` 用户信息

运行：

```bash
set CATOAUTH_CLIENT_ID=your-client-id
set CATOAUTH_REDIRECT_URI=http://127.0.0.1:8001/php_demo.php?action=callback
php -S 127.0.0.1:8001 sdk/php_demo.php
```

> Windows 本地若 curl 报 CA 证书错误，可设置 `CATOAUTH_CA_BUNDLE` 指向 `cacert.pem`。
> CatOauth 开启 `enforce` 灰度后，`client_id` 需在 `oauth_clients` 表登记，且 `redirect_uri` 必须与登记值完全一致。

## 许可证

MIT License

## 贡献

欢迎提交Issue和Pull Request！
