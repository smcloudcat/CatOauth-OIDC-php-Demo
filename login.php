<?php
/**
 * OIDC 登录页面
 * 启动OIDC授权流程
 */

session_start();

// 加载配置
$config = require_once 'config.php';

// 引入OIDC配置类
require_once 'OIDCConfig.php';

// 引入日志类
require_once 'Logger.php';

// 创建日志实例
$logger = new Logger(null, true);

$logger->info('=== Login Page Access ===');
$logger->info('Session check', [
    'has_user' => isset($_SESSION['user']),
    'has_oidc_config' => isset($_SESSION['oidc_config']),
]);

// 检查用户是否已登录
if (isset($_SESSION['user'])) {
    $logger->info('User already logged in, redirecting to profile');
    header('Location: profile.php');
    exit;
}

// 创建OIDC配置实例
try {
    $oidcConfig = new OIDCConfig(
        $config['oidc']['issuer'],
        $config['oidc']['client_id'],
        $config['oidc']['client_secret'],
        $config['oidc']['redirect_uri'],
        $config['oidc']['scope']
    );
    
    // 获取OIDC配置（使用缓存）
    $useCache = isset($config['oidc']['use_cache']) ? $config['oidc']['use_cache'] : true;
    $discoveryConfig = $oidcConfig->fetchDiscoveryConfig($useCache);
    
    $logger->info('OIDC Discovery Config fetched successfully', [
        'issuer' => $oidcConfig->getIssuer(),
        'authorization_endpoint' => $oidcConfig->getAuthorizationEndpoint(),
        'token_endpoint' => $oidcConfig->getTokenEndpoint(),
        'userinfo_endpoint' => $oidcConfig->getUserinfoEndpoint(),
    ]);
    
    // 保存OIDC配置到会话，供callback.php使用
    $_SESSION['oidc_config'] = [
        'issuer' => $oidcConfig->getIssuer(),
        'client_id' => $oidcConfig->getClientId(),
        'client_secret' => $oidcConfig->getClientSecret(),
        'redirect_uri' => $oidcConfig->getRedirectUri(),
        'scope' => $oidcConfig->getScope(),
    ];
    
    $logger->logOidcConfig($_SESSION['oidc_config']);
    
} catch (Exception $e) {
    $logger->error('Failed to fetch OIDC configuration', [
        'exception' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);
    
    die('<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>错误</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
        .error-container { background: white; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); text-align: center; max-width: 500px; width: 100%; }
        .error-icon { font-size: 48px; margin-bottom: 20px; }
        .error-title { color: #d32f2f; margin-bottom: 10px; }
        .error-message { color: #666; margin-bottom: 20px; }
        .error-details { background: #fff3cd; padding: 15px; border-radius: 8px; text-align: left; margin-bottom: 20px; font-size: 12px; }
        .error-details pre { white-space: pre-wrap; word-wrap: break-word; margin: 10px 0; }
        .retry-btn { display: inline-block; background: #667eea; color: white; text-decoration: none; padding: 10px 24px; border-radius: 4px; margin: 5px; }
        .log-btn { display: inline-block; background: #4caf50; color: white; text-decoration: none; padding: 10px 24px; border-radius: 4px; margin: 5px; }
    </style>
</head>
<body>
    <div class="error-container">
        <div class="error-icon">⚠️</div>
        <h2 class="error-title">配置错误</h2>
        <p class="error-message">' . htmlspecialchars($e->getMessage()) . '</p>
        <div class="error-details">
            <strong>调试信息:</strong>
            <pre>' . htmlspecialchars($e->getTraceAsString()) . '</pre>
        </div>
        <div>
            <a href="javascript:location.reload()" class="retry-btn">重试</a>
            <a href="view_logs.php" class="log-btn">查看日志</a>
        </div>
    </div>
</body>
</html>');
}

// 生成随机state参数（用于防止CSRF攻击）
$state = bin2hex(random_bytes(16));
$_SESSION['oauth_state'] = $state;

// 生成随机nonce参数（用于防止重放攻击）
$nonce = bin2hex(random_bytes(16));
$_SESSION['oauth_nonce'] = $nonce;

$logger->info('Generated security parameters', [
    'state' => $state,
    'nonce' => $nonce,
]);

// 构建授权URL
$params = [
    'response_type' => $config['oidc']['response_type'],
    'client_id' => $oidcConfig->getClientId(),
    'redirect_uri' => $oidcConfig->getRedirectUri(),
    'scope' => $oidcConfig->getScope(),
    'state' => $state,
    'nonce' => $nonce,
];

$authUrl = $oidcConfig->getAuthorizationEndpoint() . '?' . http_build_query($params);

$logger->info('Authorization URL generated', [
    'auth_url' => $authUrl,
    'params' => $params,
]);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - <?php echo htmlspecialchars($config['app']['name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            padding: 40px;
            max-width: 400px;
            width: 100%;
            text-align: center;
        }
        
        .logo {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            margin: 0 auto 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: white;
        }
        
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 24px;
        }
        
        .subtitle {
            color: #666;
            margin-bottom: 30px;
            font-size: 14px;
        }
        
        .login-btn {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            padding: 14px 32px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
            border: none;
            cursor: pointer;
            width: 100%;
        }
        
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .login-btn:active {
            transform: translateY(0);
        }
        
        .features {
            margin-top: 30px;
            text-align: left;
        }
        
        .feature {
            display: flex;
            align-items: center;
            margin-bottom: 12px;
            color: #555;
            font-size: 14px;
        }
        
        .feature-icon {
            width: 20px;
            height: 20px;
            background: #e8f5e9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 10px;
            color: #4caf50;
            font-size: 12px;
        }
        
        .footer {
            margin-top: 30px;
            color: #999;
            font-size: 12px;
        }
        
        .provider-info {
            margin-top: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 12px;
            color: #666;
        }
        
        .provider-info strong {
            color: #333;
        }
        
        .debug-link {
            margin-top: 15px;
        }
        
        .debug-link a {
            color: #999;
            text-decoration: none;
            font-size: 12px;
        }
        
        .debug-link a:hover {
            color: #667eea;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">🔐</div>
        <h1>欢迎登录</h1>
        <p class="subtitle">使用OIDC协议安全登录</p>
        
        <a href="<?php echo htmlspecialchars($authUrl); ?>" class="login-btn">
            使用OIDC登录
        </a>
        
        <div class="features">
            <div class="feature">
                <span class="feature-icon">✓</span>
                <span>安全的身份验证</span>
            </div>
            <div class="feature">
                <span class="feature-icon">✓</span>
                <span>标准OIDC协议</span>
            </div>
            <div class="feature">
                <span class="feature-icon">✓</span>
                <span>单点登录支持</span>
            </div>
        </div>
        
        <div class="provider-info">
            <strong>身份提供商:</strong> <?php echo htmlspecialchars($oidcConfig->getIssuer()); ?><br>
            <strong>配置来源:</strong> Well-Known URL
        </div>
        
        <div class="debug-link">
            <a href="view_logs.php">📋 查看日志</a>
        </div>
        
        <div class="footer">
            <?php echo htmlspecialchars($config['app']['name']); ?>
        </div>
    </div>
</body>
</html>
