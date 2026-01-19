<?php
/**
 * 日志记录类
 * 用于记录OIDC登录过程中的详细信息，便于调试和问题排查
 */

class Logger
{
    private $logFile;
    private $enabled;
    
    /**
     * 构造函数
     * 
     * @param string $logFile 日志文件路径
     * @param bool $enabled 是否启用日志
     */
    public function __construct($logFile = null, $enabled = true)
    {
        if ($logFile === null) {
            $logDir = __DIR__ . '/logs';
            if (!is_dir($logDir)) {
                mkdir($logDir, 0755, true);
            }
            $logFile = $logDir . '/oidc_' . date('Y-m-d') . '.log';
        }
        
        $this->logFile = $logFile;
        $this->enabled = $enabled;
    }
    
    /**
     * 记录日志
     * 
     * @param string $level 日志级别（INFO, WARNING, ERROR）
     * @param string $message 日志消息
     * @param array $context 上下文数据
     */
    public function log($level, $message, $context = [])
    {
        if (!$this->enabled) {
            return;
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? ' | Context: ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : '';
        
        $logEntry = "[{$timestamp}] [{$level}] {$message}{$contextStr}\n";
        
        file_put_contents($this->logFile, $logEntry, FILE_APPEND);
    }
    
    /**
     * 记录信息日志
     */
    public function info($message, $context = [])
    {
        $this->log('INFO', $message, $context);
    }
    
    /**
     * 记录警告日志
     */
    public function warning($message, $context = [])
    {
        $this->log('WARNING', $message, $context);
    }
    
    /**
     * 记录错误日志
     */
    public function error($message, $context = [])
    {
        $this->log('ERROR', $message, $context);
    }
    
    /**
     * 记录调试日志
     */
    public function debug($message, $context = [])
    {
        $this->log('DEBUG', $message, $context);
    }
    
    /**
     * 记录HTTP请求详情
     */
    public function logHttpRequest($url, $method, $headers = [], $body = null)
    {
        $this->debug('HTTP Request', [
            'url' => $url,
            'method' => $method,
            'headers' => $headers,
            'body' => $body,
        ]);
    }
    
    /**
     * 记录HTTP响应详情
     */
    public function logHttpResponse($httpCode, $response, $curlInfo = [])
    {
        $this->debug('HTTP Response', [
            'http_code' => $httpCode,
            'response' => $response,
            'curl_info' => $curlInfo,
        ]);
    }
    
    /**
     * 记录OIDC配置
     */
    public function logOidcConfig($config)
    {
        $this->info('OIDC Configuration', [
            'issuer' => isset($config['issuer']) ? $config['issuer'] : 'N/A',
            'client_id' => isset($config['client_id']) ? $config['client_id'] : 'N/A',
            'redirect_uri' => isset($config['redirect_uri']) ? $config['redirect_uri'] : 'N/A',
            'scope' => isset($config['scope']) ? $config['scope'] : 'N/A',
        ]);
    }
    
    /**
     * 记录用户信息
     */
    public function logUserInfo($userInfo)
    {
        $this->info('User Info', $userInfo);
    }
    
    /**
     * 记录Token信息
     */
    public function logTokenInfo($tokenData)
    {
        // 隐藏敏感信息
        $safeTokenData = $tokenData;
        if (isset($safeTokenData['access_token'])) {
            $safeTokenData['access_token'] = substr($safeTokenData['access_token'], 0, 20) . '...';
        }
        if (isset($safeTokenData['id_token'])) {
            $safeTokenData['id_token'] = substr($safeTokenData['id_token'], 0, 20) . '...';
        }
        if (isset($safeTokenData['refresh_token'])) {
            $safeTokenData['refresh_token'] = substr($safeTokenData['refresh_token'], 0, 20) . '...';
        }
        
        $this->info('Token Info', $safeTokenData);
    }
    
    /**
     * 获取日志文件路径
     */
    public function getLogFile()
    {
        return $this->logFile;
    }
    
    /**
     * 清空日志文件
     */
    public function clear()
    {
        if (file_exists($this->logFile)) {
            file_put_contents($this->logFile, '');
        }
    }
    
    /**
     * 读取最近的日志
     */
    public function readRecent($lines = 50)
    {
        if (!file_exists($this->logFile)) {
            return '日志文件不存在';
        }
        
        $file = file($this->logFile);
        $recentLines = array_slice($file, -$lines);
        
        return implode('', $recentLines);
    }
}
