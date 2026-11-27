<?php
/**
 * CatOauth OAuth2 / OIDC 对接 SDK 示例（PHP 7.4+，需要 curl 扩展）
 *
 * 运行：
 *   set CATOAUTH_CLIENT_ID=demo
 *   set CATOAUTH_REDIRECT_URI=http://127.0.0.1:8000/php_demo.php?action=callback
 *   set CATOAUTH_CLIENT_SECRET=your-client-secret   （可选，服务端配置了密钥时必填）
 *   php -S 127.0.0.1:8000 php_demo.php
 *
 * 对接须知（CatOauth 当前策略）：
 * 1. 公共客户端：未配置 client_secret，令牌请求表单里必须带 client_id。
 * 2. 机密客户端：服务端为该 client_id 配置密钥后，本示例需设置 CATOAUTH_CLIENT_SECRET，
 *    默认使用 client_secret_basic（可设 CATOAUTH_TOKEN_AUTH_METHOD=client_secret_post）。
 * 3. 灰度 enforce（正式）模式下，所有客户端都必须配置密钥、client_id 必须已登记，
 *    redirect_uri 与登记值必须完全一致。
 * 4. 推荐始终使用 PKCE（S256）；force_pkce=1 的客户端强制要求。
 * 5. scope：openid profile email username avatar
 *    - /oidc/userinfo -> sub / name / preferred_username / picture / email / email_verified
 *    - /api/me        -> id / username / nickname / email / avatar
 * 6. Windows 本地调试时若 curl 报 “self-signed certificate in certificate chain”，
 *    说明 PHP 未配置 CA 根证书：下载 cacert.pem 后设置环境变量
 *    CATOAUTH_CA_BUNDLE=C:\path\to\cacert.pem（或在 php.ini 配置 curl.cainfo）。
 */

declare(strict_types=1);
session_start();

final class CatOAuthClient
{
    private string $clientId;
    private ?string $clientSecret;
    private string $tokenAuthMethod;
    private string $redirectUri;
    private string $issuer;
    private string $scope;

    public function __construct(
        string $clientId,
        string $redirectUri,
        string $issuer = 'https://oauth.lwcat.cn',
        string $scope = 'openid profile email',
        ?string $clientSecret = null,
        string $tokenAuthMethod = 'client_secret_basic'
    ) {
        $this->clientId = $clientId;
        $this->clientSecret = ($clientSecret !== null && $clientSecret !== '') ? $clientSecret : null;
        $this->tokenAuthMethod = $tokenAuthMethod;
        $this->redirectUri = $redirectUri;
        $this->issuer = rtrim($issuer, '/');
        $this->scope = $scope;
    }

    /** 生成 PKCE (code_verifier, code_challenge)，固定 S256 */
    public static function createPkcePair(): array
    {
        $verifier = bin2hex(random_bytes(48)); // 96 字符
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return [$verifier, $challenge];
    }

    /** 1. 拼接授权地址 */
    public function buildAuthorizeUrl(string $state, string $codeChallenge): string
    {
        $params = [
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => $this->scope,
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];
        return $this->issuer . '/oauth/authorize?' . http_build_query($params);
    }

    /** 2. 授权码换令牌（公共客户端 / 机密客户端自动切换） */
    public function exchangeCode(string $code, string $codeVerifier): array
    {
        $data = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri,
            'code_verifier' => $codeVerifier,
        ];
        $headers = [];
        if ($this->clientSecret === null) {
            $data['client_id'] = $this->clientId; // 公共客户端必填
        } elseif ($this->tokenAuthMethod === 'client_secret_post') {
            $data['client_id'] = $this->clientId;
            $data['client_secret'] = $this->clientSecret;
        } else {
            // RFC 6749 §2.3.1：client_id / client_secret 先做 URL 编码再拼 Basic
            $basic = rawurlencode($this->clientId) . ':' . rawurlencode($this->clientSecret);
            $headers[] = 'Authorization: Basic ' . base64_encode($basic);
        }
        $payload = $this->postForm($this->issuer . '/oauth/token', $data, $headers);
        if (!isset($payload['access_token'])) {
            throw new RuntimeException('换取令牌失败: ' . json_encode($payload, JSON_UNESCAPED_UNICODE));
        }
        return $payload;
    }

    /** 3. OIDC 标准 UserInfo */
    public function getUserInfo(string $accessToken): array
    {
        return $this->getJson($this->issuer . '/oidc/userinfo', $accessToken);
    }

    /** 3.1 CatOauth 自有用户信息接口 */
    public function getApiMe(string $accessToken): array
    {
        return $this->getJson($this->issuer . '/api/me', $accessToken);
    }

    // ------------------------------------------------------------------
    // 内部 HTTP 工具
    // ------------------------------------------------------------------
    /** 可选：通过 CATOAUTH_CA_BUNDLE 指定 CA 根证书（Windows 本地调试常用） */
    private function applySslOptions($ch): void
    {
        $caBundle = getenv('CATOAUTH_CA_BUNDLE');
        if ($caBundle) {
            curl_setopt($ch, CURLOPT_CAINFO, $caBundle);
        }
    }

    private function postForm(string $url, array $data, array $extraHeaders = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $extraHeaders),
        ]);
        $this->applySslOptions($ch);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($errno !== 0 || $body === false) {
            throw new RuntimeException('请求令牌端点失败: ' . $error);
        }
        return json_decode($body, true) ?: [];
    }

    private function getJson(string $url, string $accessToken): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Accept: application/json',
            ],
        ]);
        $this->applySslOptions($ch);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0 || $body === false) {
            throw new RuntimeException('请求用户信息失败: ' . $error);
        }
        $data = json_decode($body, true) ?: [];
        if ($status !== 200) {
            throw new RuntimeException('用户信息接口返回 ' . $status . ': ' . $body);
        }
        return $data;
    }
}

// ----------------------------------------------------------------------
// 演示流程
// ----------------------------------------------------------------------
$clientId = getenv('CATOAUTH_CLIENT_ID') ?: 'demo';
$redirectUri = getenv('CATOAUTH_REDIRECT_URI')
    ?: 'http://127.0.0.1:8000/php_demo.php?action=callback';
$issuer = getenv('CATOAUTH_ISSUER') ?: 'https://oauth.lwcat.cn';
$clientSecret = getenv('CATOAUTH_CLIENT_SECRET') ?: null;
$tokenAuthMethod = getenv('CATOAUTH_TOKEN_AUTH_METHOD') ?: 'client_secret_basic';
$oauth = new CatOAuthClient($clientId, $redirectUri, $issuer,
    'openid profile email username avatar', $clientSecret, $tokenAuthMethod);

$action = $_GET['action'] ?? 'index';

try {
    if ($action === 'login') {
        // 1. 生成 state + PKCE 并跳转授权页
        $state = bin2hex(random_bytes(16));
        [$verifier, $challenge] = CatOAuthClient::createPkcePair();
        $_SESSION['oauth_state'] = $state;
        $_SESSION['code_verifier'] = $verifier;
        header('Location: ' . $oauth->buildAuthorizeUrl($state, $challenge));
        exit;
    }

    if ($action === 'callback') {
        // 2. 校验 state，用授权码换令牌
        if (!empty($_GET['error'])) {
            throw new RuntimeException('授权失败: ' . $_GET['error'] . ' '
                . ($_GET['error_description'] ?? ''));
        }
        $state = $_GET['state'] ?? '';
        if (empty($_SESSION['oauth_state']) || !hash_equals($_SESSION['oauth_state'], $state)) {
            throw new RuntimeException('state 校验失败，请重新登录');
        }
        unset($_SESSION['oauth_state']);

        $code = $_GET['code'] ?? '';
        $verifier = $_SESSION['code_verifier'] ?? '';
        unset($_SESSION['code_verifier']);
        if ($code === '' || $verifier === '') {
            throw new RuntimeException('缺少 code 或 code_verifier');
        }

        $token = $oauth->exchangeCode($code, $verifier);
        $_SESSION['access_token'] = $token['access_token'];
        $_SESSION['id_token'] = $token['id_token'] ?? null;
        header('Location: php_demo.php?action=profile');
        exit;
    }

    if ($action === 'logout') {
        session_destroy();
        header('Location: php_demo.php');
        exit;
    }

    if ($action === 'profile') {
        // 3. 拉取用户信息
        $accessToken = $_SESSION['access_token'] ?? '';
        if ($accessToken === '') {
            header('Location: php_demo.php?action=login');
            exit;
        }
        $result = [
            'userinfo' => $oauth->getUserInfo($accessToken),
            'api_me' => $oauth->getApiMe($accessToken),
        ];
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    // 首页
    $loggedIn = !empty($_SESSION['access_token']);
    header('Content-Type: text/html; charset=utf-8');
    echo '<h2>CatOauth PHP SDK Demo</h2>';
    echo '<p><a href="php_demo.php?action=login">使用 CatOauth 登录</a></p>';
    if ($loggedIn) {
        echo '<p><a href="php_demo.php?action=profile">查看用户信息</a> | '
            . '<a href="php_demo.php?action=logout">退出</a></p>';
    }
} catch (Throwable $e) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
