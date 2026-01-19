<?php
/**
 * OIDC 配置获取类
 * 通过Well-Known URL动态获取OIDC提供商的配置信息
 */

class OIDCConfig
{
    private $issuer;
    private $clientId;
    private $clientSecret;
    private $redirectUri;
    private $scope;
    private $configCache;
    private $configCacheFile;
    
    /**
     * 构造函数
     * 
     * @param string $issuer OIDC提供商的Issuer URL
     * @param string $clientId 客户端ID
     * @param string $clientSecret 客户端密钥
     * @param string $redirectUri 回调地址
     * @param string $scope 请求的作用域
     */
    public function __construct($issuer, $clientId, $clientSecret, $redirectUri, $scope = 'openid profile email')
    {
        $this->issuer = rtrim($issuer, '/');
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->redirectUri = $redirectUri;
        $this->scope = $scope;
        $this->configCacheFile = __DIR__ . '/cache/oidc_config_' . md5($this->issuer) . '.json';
        $this->configCache = null;
    }
    
    /**
     * 获取Well-Known配置URL
     * 
     * @return string
     */
    private function getWellKnownUrl()
    {
        return $this->issuer . '/.well-known/openid-configuration';
    }
    
    /**
     * 从缓存加载配置
     * 
     * @return array|null
     */
    private function loadFromCache()
    {
        if (file_exists($this->configCacheFile)) {
            $cacheData = json_decode(file_get_contents($this->configCacheFile), true);
            if ($cacheData && isset($cacheData['expires_at']) && $cacheData['expires_at'] > time()) {
                return $cacheData['config'];
            }
        }
        return null;
    }
    
    /**
     * 保存配置到缓存
     * 
     * @param array $config
     * @param int $ttl 缓存有效期（秒）
     */
    private function saveToCache($config, $ttl = 3600)
    {
        $cacheDir = dirname($this->configCacheFile);
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }
        
        $cacheData = [
            'config' => $config,
            'expires_at' => time() + $ttl,
        ];
        
        file_put_contents($this->configCacheFile, json_encode($cacheData, JSON_PRETTY_PRINT));
    }
    
    /**
     * 从Well-Known URL获取OIDC配置
     * 
     * @param bool $useCache 是否使用缓存
     * @return array
     * @throws Exception
     */
    public function fetchDiscoveryConfig($useCache = true)
    {
        // 尝试从缓存加载
        if ($useCache) {
            $cachedConfig = $this->loadFromCache();
            if ($cachedConfig) {
                $this->configCache = $cachedConfig;
                return $cachedConfig;
            }
        }
        
        $wellKnownUrl = $this->getWellKnownUrl();
        
        $ch = curl_init($wellKnownUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Accept: application/json',
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        if ($curlError) {
            throw new Exception("请求Well-Known配置失败: {$curlError}");
        }
        
        if ($httpCode !== 200) {
            throw new Exception("获取Well-Known配置失败，HTTP状态码: {$httpCode}");
        }
        
        $config = json_decode($response, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("解析Well-Known配置失败: " . json_last_error_msg());
        }
        
        // 验证必需的端点
        $requiredEndpoints = [
            'authorization_endpoint',
            'token_endpoint',
            'userinfo_endpoint',
        ];
        
        foreach ($requiredEndpoints as $endpoint) {
            if (!isset($config[$endpoint])) {
                throw new Exception("Well-Known配置缺少必需的端点: {$endpoint}");
            }
        }
        
        // 保存到缓存
        $this->saveToCache($config);
        $this->configCache = $config;
        
        return $config;
    }
    
    /**
     * 获取授权端点
     * 
     * @return string
     */
    public function getAuthorizationEndpoint()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        return $this->configCache['authorization_endpoint'];
    }
    
    /**
     * 获取Token端点
     * 
     * @return string
     */
    public function getTokenEndpoint()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        return $this->configCache['token_endpoint'];
    }
    
    /**
     * 获取用户信息端点
     * 
     * @return string
     */
    public function getUserinfoEndpoint()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        return $this->configCache['userinfo_endpoint'];
    }
    
    /**
     * 获取JWKS端点
     * 
     * @return string|null
     */
    public function getJwksUri()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        return isset($this->configCache['jwks_uri']) ? $this->configCache['jwks_uri'] : null;
    }
    
    /**
     * 获取注销端点
     * 
     * @return string|null
     */
    public function getEndSessionEndpoint()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        return isset($this->configCache['end_session_endpoint']) ? $this->configCache['end_session_endpoint'] : null;
    }
    
    /**
     * 获取客户端ID
     * 
     * @return string
     */
    public function getClientId()
    {
        return $this->clientId;
    }
    
    /**
     * 获取客户端密钥
     * 
     * @return string
     */
    public function getClientSecret()
    {
        return $this->clientSecret;
    }
    
    /**
     * 获取回调地址
     * 
     * @return string
     */
    public function getRedirectUri()
    {
        return $this->redirectUri;
    }
    
    /**
     * 获取作用域
     * 
     * @return string
     */
    public function getScope()
    {
        return $this->scope;
    }
    
    /**
     * 获取Issuer
     * 
     * @return string
     */
    public function getIssuer()
    {
        return $this->issuer;
    }
    
    /**
     * 获取完整的配置数组
     * 
     * @return array
     */
    public function getConfig()
    {
        if (!$this->configCache) {
            $this->fetchDiscoveryConfig();
        }
        
        return [
            'issuer' => $this->issuer,
            'authorization_endpoint' => $this->getAuthorizationEndpoint(),
            'token_endpoint' => $this->getTokenEndpoint(),
            'userinfo_endpoint' => $this->getUserinfoEndpoint(),
            'jwks_uri' => $this->getJwksUri(),
            'end_session_endpoint' => $this->getEndSessionEndpoint(),
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'scope' => $this->scope,
        ];
    }
    
    /**
     * 清除配置缓存
     */
    public function clearCache()
    {
        if (file_exists($this->configCacheFile)) {
            unlink($this->configCacheFile);
        }
        $this->configCache = null;
    }
}
