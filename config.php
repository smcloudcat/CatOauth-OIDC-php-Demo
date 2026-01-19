<?php
/**
 * OIDC 配置文件
 * 使用Well-Known URL动态获取OIDC提供商的配置信息
 */

return [
    // OIDC提供商配置
    'oidc' => [
        // Issuer URL（OIDC提供商的根URL）
        // 系统会自动从 {issuer}/.well-known/openid-configuration 获取配置
        'issuer' => 'https://oauth.lwcat.cn',
        
         // 客户端ID（在OIDC提供商处注册应用后获得，CatOauth可以随便填，显示授权的应用名称）
        'client_id' => 'YOUR_CLIENT_ID_HERE',
        
        // 客户端密钥（在OIDC提供商处注册应用后获得，CatOauth可以随便填）
        'client_secret' => 'YOUR_CLIENT_SECRET_HERE',
        
        // 回调地址（必须与在OIDC提供商处注册的回调地址一致）
        'redirect_uri' => 'https://测试域名/callback.php',
        
        // 作用域（openid是必须的）
        'scope' => 'openid profile email',
        
        // 响应类型（code表示使用授权码流程）
        'response_type' => 'code',
        
        // 是否使用配置缓存（默认开启，可提高性能）
        'use_cache' => true,
        
        // 配置缓存有效期（秒）
        'cache_ttl' => 3600,
    ],
    
    // 会话配置
    'session' => [
        'name' => 'oidc_session',
        'lifetime' => 3600, // 会话有效期（秒）
    ],
    
    // 应用配置
    'app' => [
        'base_url' => 'https://测试域名',
        'name' => 'OIDC 登录系统',
    ],
];
