<?php
/**
 * OIDC 回调处理页面
 * 处理OIDC提供商的回调，交换授权码获取token，并获取用户信息
 */

session_start();

// 加载配置
$config = require_once 'config.php';

// 引入OIDC配置类
require_once 'OIDCConfig.php';

// 引入日志类
require_once 'Logger.php';

// 引入ID Token校验类
require_once 'IDTokenVerifier.php';

// 创建日志实例
$logger = new Logger(null, true);

// 错误处理函数
function handleError($message, $code = 400, $logger = null, $debugInfo = []) {
    http_response_code($code);
    
    if ($logger) {
        $logger->error($message, $debugInfo);
    }
    
    $debugHtml = '';
    if (!empty($debugInfo)) {
        $debugHtml = '<div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 8px; text-align: left;">
            <strong>调试信息:</strong><br>
            <pre style="white-space: pre-wrap; word-wrap: break-word; font-size: 12px; margin: 10px 0;">' . htmlspecialchars(json_encode($debugInfo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>
        </div>';
    }
    
    echo "<!DOCTYPE html>
<html lang='zh-CN'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>错误</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f5f5; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 20px; }
        .error-container { background: white; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); text-align: center; max-width: 600px; width: 100%; }
        .error-icon { font-size: 48px; margin-bottom: 20px; }
        .error-title { color: #d32f2f; margin-bottom: 10px; }
        .error-message { color: #666; margin-bottom: 20px; }
        .back-btn { display: inline-block; background: #667eea; color: white; text-decoration: none; padding: 10px 24px; border-radius: 4px; margin: 10px; }
        .log-btn { display: inline-block; background: #4caf50; color: white; text-decoration: none; padding: 10px 24px; border-radius: 4px; margin: 10px; }
    </style>
</head>
<body>
    <div class='error-container'>
        <div class='error-icon'>❌</div>
        <h2 class='error-title'>登录失败</h2>
        <p class='error-message'>" . htmlspecialchars($message) . "</p>
        {$debugHtml}
        <div>
            <a href='login.php' class='back-btn'>返回登录</a>
            <a href='view_logs.php' class='log-btn'>查看日志</a>
        </div>
    </div>
</body>
</html>";
    exit;
}

$logger->info('=== Callback Start ===');
$logger->info('Request Method', ['method' => $_SERVER['REQUEST_METHOD']]);
$logger->info('GET Parameters', $_GET);
$logger->info('POST Parameters', $_POST);

// 检查是否有错误参数
if (isset($_GET['error'])) {
    $error = $_GET['error'];
    $errorDescription = isset($_GET['error_description']) ? $_GET['error_description'] : '未知错误';
    $errorUri = isset($_GET['error_uri']) ? $_GET['error_uri'] : '';
    
    $logger->error('OIDC Provider returned error', [
        'error' => $error,
        'error_description' => $errorDescription,
        'error_uri' => $errorUri,
    ]);
    
    handleError("OIDC提供商返回错误: {$error} - {$errorDescription}", 400, $logger, [
        'error' => $error,
        'error_description' => $errorDescription,
        'error_uri' => $errorUri,
    ]);
}

// 检查是否有授权码
if (!isset($_GET['code'])) {
    $logger->error('No authorization code received');
    handleError('未收到授权码', 400, $logger);
}

// 验证state参数（防止CSRF攻击）
if (!isset($_GET['state']) || $_GET['state'] !== $_SESSION['oauth_state']) {
    $logger->error('State parameter validation failed', [
        'received_state' => isset($_GET['state']) ? $_GET['state'] : 'not set',
        'expected_state' => isset($_SESSION['oauth_state']) ? $_SESSION['oauth_state'] : 'not set',
    ]);
    handleError('State参数验证失败，可能存在CSRF攻击', 400, $logger, [
        'received_state' => isset($_GET['state']) ? $_GET['state'] : 'not set',
        'expected_state' => isset($_SESSION['oauth_state']) ? $_SESSION['oauth_state'] : 'not set',
    ]);
}

// 获取授权码
$code = $_GET['code'];
$logger->info('Authorization code received', ['code_length' => strlen($code)]);

// 从会话中获取OIDC配置
if (!isset($_SESSION['oidc_config'])) {
    $logger->error('Session expired or missing oidc_config');
    handleError('会话已过期，请重新登录', 400, $logger);
}

$oidcConfigData = $_SESSION['oidc_config'];
$logger->logOidcConfig($oidcConfigData);

// 创建OIDC配置实例
try {
    $oidcConfig = new OIDCConfig(
        $oidcConfigData['issuer'],
        $oidcConfigData['client_id'],
        $oidcConfigData['client_secret'],
        $oidcConfigData['redirect_uri'],
        $oidcConfigData['scope']
    );
    
    // 获取OIDC配置
    $useCache = isset($config['oidc']['use_cache']) ? $config['oidc']['use_cache'] : true;
    $discoveryConfig = $oidcConfig->fetchDiscoveryConfig($useCache);
    
    $logger->info('OIDC Discovery Config fetched', [
        'authorization_endpoint' => $oidcConfig->getAuthorizationEndpoint(),
        'token_endpoint' => $oidcConfig->getTokenEndpoint(),
        'userinfo_endpoint' => $oidcConfig->getUserinfoEndpoint(),
    ]);
    
} catch (Exception $e) {
    $logger->error('Failed to fetch OIDC configuration', [
        'exception' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);
    handleError('获取OIDC配置失败: ' . $e->getMessage(), 500, $logger, [
        'exception' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);
}

// 准备token请求参数
$tokenParams = [
    'grant_type' => 'authorization_code',
    'code' => $code,
    'redirect_uri' => $oidcConfig->getRedirectUri(),
    'client_id' => $oidcConfig->getClientId(),
    'client_secret' => $oidcConfig->getClientSecret(),
];

$logger->info('Preparing token request', [
    'token_endpoint' => $oidcConfig->getTokenEndpoint(),
    'grant_type' => $tokenParams['grant_type'],
    'redirect_uri' => $tokenParams['redirect_uri'],
    'client_id' => $tokenParams['client_id'],
    'client_secret_length' => strlen($tokenParams['client_secret']),
    'code_length' => strlen($tokenParams['code']),
]);

// 发送POST请求获取token
$tokenEndpoint = $oidcConfig->getTokenEndpoint();
$ch = curl_init($tokenEndpoint);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($tokenParams));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/x-www-form-urlencoded',
    'Accept: application/json',
]);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
curl_setopt($ch, CURLOPT_VERBOSE, false);

$logger->logHttpRequest($tokenEndpoint, 'POST', [
    'Content-Type: application/x-www-form-urlencoded',
    'Accept: application/json',
], http_build_query($tokenParams));

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
$curlErrno = curl_errno($ch);
$curlInfo = curl_getinfo($ch);

$logger->logHttpResponse($httpCode, $response, $curlInfo);

curl_close($ch);

if ($curlError) {
    $logger->error('cURL error during token request', [
        'error' => $curlError,
        'errno' => $curlErrno,
    ]);
    handleError('请求token时发生网络错误: ' . $curlError, 500, $logger, [
        'curl_error' => $curlError,
        'curl_errno' => $curlErrno,
        'curl_info' => $curlInfo,
    ]);
}

$logger->info('Token response received', [
    'http_code' => $httpCode,
    'response_length' => strlen($response),
]);

if ($httpCode !== 200) {
    $logger->error('Token request failed with non-200 status', [
        'http_code' => $httpCode,
        'response' => $response,
        'curl_info' => $curlInfo,
    ]);
    
    // 尝试解析错误响应
    $errorResponse = json_decode($response, true);
    $errorMessage = "获取token失败，HTTP状态码: {$httpCode}";
    $debugInfo = [
        'http_code' => $httpCode,
        'response' => $response,
        'curl_info' => $curlInfo,
    ];
    
    if ($errorResponse) {
        $errorMessage .= " - " . json_encode($errorResponse, JSON_UNESCAPED_UNICODE);
        $debugInfo['parsed_error'] = $errorResponse;
    }
    
    handleError($errorMessage, $httpCode, $logger, $debugInfo);
}

$tokenData = json_decode($response, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    $logger->error('Failed to parse token response', [
        'json_error' => json_last_error_msg(),
        'response' => $response,
    ]);
    handleError('解析token响应失败: ' . json_last_error_msg(), 500, $logger, [
        'json_error' => json_last_error_msg(),
        'response' => $response,
    ]);
}

// 检查是否成功获取token
if (!isset($tokenData['access_token'])) {
    $logger->error('No access_token in response', [
        'token_data' => $tokenData,
    ]);
    handleError('未收到access_token: ' . $response, 500, $logger, [
        'token_data' => $tokenData,
    ]);
}

$logger->logTokenInfo($tokenData);

// 保存token到会话
$_SESSION['access_token'] = $tokenData['access_token'];
if (isset($tokenData['id_token'])) {
    $_SESSION['id_token'] = $tokenData['id_token'];
}
if (isset($tokenData['refresh_token'])) {
    $_SESSION['refresh_token'] = $tokenData['refresh_token'];
}
if (isset($tokenData['expires_in'])) {
    $_SESSION['token_expires'] = time() + $tokenData['expires_in'];
}

// 校验并解析ID Token（如果存在）：必须验签，未通过校验的 claims 一律不使用
$userInfo = [];
if (isset($tokenData['id_token'])) {
    try {
        $verifier = new IDTokenVerifier(
            $oidcConfig->getIssuer(),
            $oidcConfig->getClientId(),
            $oidcConfig->getJwksUri()
        );
        $idTokenClaims = $verifier->verify(
            $tokenData['id_token'],
            isset($_SESSION['oauth_nonce']) ? $_SESSION['oauth_nonce'] : null
        );
        $userInfo = $idTokenClaims;
        $logger->info('ID Token verified', [
            'sub' => isset($userInfo['sub']) ? $userInfo['sub'] : 'N/A',
            'iss' => isset($userInfo['iss']) ? $userInfo['iss'] : 'N/A',
            'aud' => isset($userInfo['aud']) ? $userInfo['aud'] : 'N/A',
        ]);
    } catch (Exception $e) {
        $logger->error('ID Token verification failed', [
            'error' => $e->getMessage(),
        ]);
        handleError('ID Token 校验失败: ' . $e->getMessage(), 401, $logger, [
            'error' => $e->getMessage(),
        ]);
    }
}

// 获取用户信息
$userinfoEndpoint = $oidcConfig->getUserinfoEndpoint();
$logger->info('Fetching user info', ['endpoint' => $userinfoEndpoint]);

$ch = curl_init($userinfoEndpoint);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Authorization: Bearer ' . $tokenData['access_token'],
    'Accept: application/json',
]);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

$logger->logHttpRequest($userinfoEndpoint, 'GET', [
    'Authorization: Bearer ' . substr($tokenData['access_token'], 0, 20) . '...',
    'Accept: application/json',
]);

$userResponse = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
$curlInfo = curl_getinfo($ch);

$logger->logHttpResponse($httpCode, $userResponse, $curlInfo);

curl_close($ch);

if ($curlError) {
    $logger->warning('Failed to fetch user info', [
        'error' => $curlError,
    ]);
} elseif ($httpCode === 200) {
    $userData = json_decode($userResponse, true);
    if ($userData) {
        // 合并用户信息（userinfo端点的信息优先）
        $userInfo = array_merge($userInfo, $userData);
        $logger->logUserInfo($userInfo);
    }
}

// 保存用户信息到会话
$_SESSION['user'] = $userInfo;

// 清理临时会话数据
unset($_SESSION['oauth_state']);
unset($_SESSION['oauth_nonce']);
unset($_SESSION['oidc_config']);

$logger->info('=== Callback Success ===');

// 重定向到用户信息页面
header('Location: profile.php');
exit;
