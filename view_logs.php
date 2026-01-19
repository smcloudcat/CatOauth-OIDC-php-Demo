<?php
/**
 * 日志查看页面
 * 用于查看和分析OIDC登录过程中的日志
 */

session_start();

// 引入日志类
require_once 'Logger.php';

// 加载配置
$config = require_once 'config.php';

// 创建日志实例
$logger = new Logger(null, true);

// 获取日志文件路径
$logFile = $logger->getLogFile();

// 读取日志内容
$logContent = '';
if (file_exists($logFile)) {
    $logContent = file_get_contents($logFile);
}

// 清空日志
if (isset($_POST['clear_logs'])) {
    $logger->clear();
    header('Location: view_logs.php');
    exit;
}

// 获取最近的日志行数
$recentLines = 100;
if (isset($_GET['lines'])) {
    $recentLines = max(10, min(500, intval($_GET['lines'])));
}

$recentLogs = $logger->readRecent($recentLines);

// 解析日志行
function parseLogLine($line) {
    $pattern = '/\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \[(\w+)\] (.+)/';
    if (preg_match($pattern, $line, $matches)) {
        return [
            'timestamp' => $matches[1],
            'level' => $matches[2],
            'message' => $matches[3],
        ];
    }
    return null;
}

// 获取日志统计
function getLogStats($logContent) {
    $stats = [
        'INFO' => 0,
        'WARNING' => 0,
        'ERROR' => 0,
        'DEBUG' => 0,
        'total' => 0,
    ];
    
    $lines = explode("\n", $logContent);
    foreach ($lines as $line) {
        $parsed = parseLogLine($line);
        if ($parsed) {
            $level = $parsed['level'];
            if (isset($stats[$level])) {
                $stats[$level]++;
            }
            $stats['total']++;
        }
    }
    
    return $stats;
}

$logStats = getLogStats($logContent);

// 格式化日志显示
function formatLogDisplay($logContent) {
    $lines = explode("\n", $logContent);
    $html = '';
    
    foreach ($lines as $line) {
        if (empty(trim($line))) {
            continue;
        }
        
        $parsed = parseLogLine($line);
        if ($parsed) {
            $levelClass = strtolower($parsed['level']);
            $levelColor = [
                'info' => '#2196f3',
                'warning' => '#ff9800',
                'error' => '#f44336',
                'debug' => '#9e9e9e',
            ];
            
            $color = isset($levelColor[$levelClass]) ? $levelColor[$levelClass] : '#333';
            
            $html .= '<div class="log-line log-' . $levelClass . '">';
            $html .= '<span class="log-timestamp">' . htmlspecialchars($parsed['timestamp']) . '</span>';
            $html .= '<span class="log-level" style="background-color: ' . $color . ';">' . htmlspecialchars($parsed['level']) . '</span>';
            $html .= '<span class="log-message">' . htmlspecialchars($parsed['message']) . '</span>';
            $html .= '</div>';
        } else {
            $html .= '<div class="log-line log-raw">' . htmlspecialchars($line) . '</div>';
        }
    }
    
    return $html;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>日志查看 - <?php echo htmlspecialchars($config['app']['name']); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #f5f7fa;
            min-height: 100vh;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .header h1 {
            color: #333;
            font-size: 24px;
        }
        
        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 10px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            border: none;
            transition: background 0.2s;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5568d3;
        }
        
        .btn-danger {
            background: #f44336;
            color: white;
        }
        
        .btn-danger:hover {
            background: #d32f2f;
        }
        
        .stats {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 20px;
            margin-bottom: 20px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }
        
        .stat-item {
            text-align: center;
            padding: 15px;
            border-radius: 8px;
            background: #f8f9fa;
        }
        
        .stat-item.error {
            background: #ffebee;
        }
        
        .stat-item.warning {
            background: #fff3e0;
        }
        
        .stat-item.info {
            background: #e3f2fd;
        }
        
        .stat-item.debug {
            background: #f5f5f5;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #333;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }
        
        .log-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .log-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .log-header h3 {
            color: #333;
            font-size: 18px;
        }
        
        .log-controls {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .log-controls select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        
        .log-content {
            background: #1e1e1e;
            border-radius: 8px;
            padding: 15px;
            max-height: 600px;
            overflow-y: auto;
            font-family: 'Courier New', monospace;
            font-size: 13px;
        }
        
        .log-line {
            padding: 5px 0;
            border-bottom: 1px solid #333;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .log-timestamp {
            color: #888;
            min-width: 180px;
        }
        
        .log-level {
            color: white;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            min-width: 60px;
            text-align: center;
        }
        
        .log-message {
            color: #e0e0e0;
            flex: 1;
            word-break: break-word;
        }
        
        .log-error .log-message {
            color: #ff6b6b;
        }
        
        .log-warning .log-message {
            color: #ffd93d;
        }
        
        .log-info .log-message {
            color: #6bcb77;
        }
        
        .log-debug .log-message {
            color: #888;
        }
        
        .log-raw {
            color: #888;
        }
        
        .no-logs {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        
        .troubleshooting {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 20px;
        }
        
        .troubleshooting h3 {
            color: #333;
            font-size: 18px;
            margin-bottom: 15px;
        }
        
        .troubleshooting ul {
            list-style: none;
            padding: 0;
        }
        
        .troubleshooting li {
            padding: 10px 0;
            border-bottom: 1px solid #eee;
            color: #555;
        }
        
        .troubleshooting li:last-child {
            border-bottom: none;
        }
        
        .troubleshooting strong {
            color: #333;
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                text-align: center;
            }
            
            .header-actions {
                justify-content: center;
            }
            
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📋 日志查看</h1>
            <div class="header-actions">
                <a href="login.php" class="btn btn-primary">返回登录</a>
                <?php if (isset($_SESSION['user'])): ?>
                    <a href="profile.php" class="btn btn-primary">用户信息</a>
                <?php endif; ?>
                <form method="POST" style="display: inline;">
                    <button type="submit" name="clear_logs" class="btn btn-danger" onclick="return confirm('确定要清空所有日志吗？');">清空日志</button>
                </form>
            </div>
        </div>
        
        <div class="stats">
            <div class="stat-item <?php echo $logStats['ERROR'] > 0 ? 'error' : ''; ?>">
                <div class="stat-value"><?php echo $logStats['ERROR']; ?></div>
                <div class="stat-label">错误</div>
            </div>
            <div class="stat-item <?php echo $logStats['WARNING'] > 0 ? 'warning' : ''; ?>">
                <div class="stat-value"><?php echo $logStats['WARNING']; ?></div>
                <div class="stat-label">警告</div>
            </div>
            <div class="stat-item info">
                <div class="stat-value"><?php echo $logStats['INFO']; ?></div>
                <div class="stat-label">信息</div>
            </div>
            <div class="stat-item debug">
                <div class="stat-value"><?php echo $logStats['DEBUG']; ?></div>
                <div class="stat-label">调试</div>
            </div>
            <div class="stat-item">
                <div class="stat-value"><?php echo $logStats['total']; ?></div>
                <div class="stat-label">总计</div>
            </div>
        </div>
        
        <div class="log-container">
            <div class="log-header">
                <h3>最近日志</h3>
                <div class="log-controls">
                    <label>显示行数:</label>
                    <select onchange="location.href='?lines=' + this.value">
                        <option value="50" <?php echo $recentLines == 50 ? 'selected' : ''; ?>>50</option>
                        <option value="100" <?php echo $recentLines == 100 ? 'selected' : ''; ?>>100</option>
                        <option value="200" <?php echo $recentLines == 200 ? 'selected' : ''; ?>>200</option>
                        <option value="500" <?php echo $recentLines == 500 ? 'selected' : ''; ?>>500</option>
                    </select>
                </div>
            </div>
            <div class="log-content">
                <?php if (empty($recentLogs)): ?>
                    <div class="no-logs">暂无日志记录</div>
                <?php else: ?>
                    <?php echo formatLogDisplay($recentLogs); ?>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="troubleshooting">
            <h3>🔧 常见问题排查</h3>
            <ul>
                <li><strong>HTTP 401 错误:</strong> 通常表示客户端ID或密钥不正确，请检查config.php中的配置</li>
                <li><strong>HTTP 400 错误:</strong> 可能是redirect_uri不匹配，请确保与OIDC提供商注册的地址一致</li>
                <li><strong>State参数验证失败:</strong> 可能是会话过期或CSRF攻击，请重新登录</li>
                <li><strong>未收到授权码:</strong> 检查OIDC提供商是否正确返回授权码</li>
                <li><strong>配置获取失败:</strong> 检查issuer URL是否正确，网络连接是否正常</li>
                <li><strong>日志文件位置:</strong> <?php echo htmlspecialchars($logFile); ?></li>
            </ul>
        </div>
    </div>
</body>
</html>
