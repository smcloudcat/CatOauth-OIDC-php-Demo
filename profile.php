<?php
/**
 * 用户信息展示页面
 * 显示从OIDC提供商获取到的用户信息
 */

session_start();

// 加载配置
$config = require_once 'config.php';

// 检查用户是否已登录
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$user = $_SESSION['user'];

// 格式化时间戳
function formatTimestamp($timestamp) {
    if (is_numeric($timestamp)) {
        return date('Y-m-d H:i:s', $timestamp);
    }
    return $timestamp;
}

// 获取头像URL
function getAvatarUrl($user) {
    if (isset($user['picture'])) {
        return $user['picture'];
    }
    if (isset($user['avatar_url'])) {
        return $user['avatar_url'];
    }
    return null;
}

// 获取显示名称
function getDisplayName($user) {
    if (isset($user['name'])) {
        return $user['name'];
    }
    if (isset($user['given_name']) && isset($user['family_name'])) {
        return $user['given_name'] . ' ' . $user['family_name'];
    }
    if (isset($user['nickname'])) {
        return $user['nickname'];
    }
    if (isset($user['preferred_username'])) {
        return $user['preferred_username'];
    }
    if (isset($user['email'])) {
        return $user['email'];
    }
    return '未知用户';
}

// 获取邮箱
function getEmail($user) {
    return isset($user['email']) ? $user['email'] : '未提供';
}

// 获取用户ID
function getUserId($user) {
    if (isset($user['sub'])) {
        return $user['sub'];
    }
    if (isset($user['user_id'])) {
        return $user['user_id'];
    }
    if (isset($user['id'])) {
        return $user['id'];
    }
    return '未知';
}

$displayName = getDisplayName($user);
$email = getEmail($user);
$userId = getUserId($user);
$avatarUrl = getAvatarUrl($user);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户信息 - <?php echo htmlspecialchars($config['app']['name']); ?></title>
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
            max-width: 900px;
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
        }
        
        .header h1 {
            color: #333;
            font-size: 24px;
        }
        
        .logout-btn {
            background: #f44336;
            color: white;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 6px;
            font-size: 14px;
            transition: background 0.2s;
        }
        
        .logout-btn:hover {
            background: #d32f2f;
        }
        
        .profile-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 40px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 30px;
        }
        
        .avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            color: white;
            flex-shrink: 0;
            overflow: hidden;
        }
        
        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .profile-info h2 {
            color: #333;
            font-size: 28px;
            margin-bottom: 8px;
        }
        
        .profile-info .email {
            color: #666;
            font-size: 16px;
            margin-bottom: 4px;
        }
        
        .profile-info .user-id {
            color: #999;
            font-size: 14px;
        }
        
        .info-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
            margin-bottom: 20px;
        }
        
        .info-section h3 {
            color: #333;
            font-size: 20px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #667eea;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
        }
        
        .info-label {
            color: #666;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        
        .info-value {
            color: #333;
            font-size: 14px;
            word-break: break-word;
        }
        
        .info-value.empty {
            color: #999;
            font-style: italic;
        }
        
        .token-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 30px;
        }
        
        .token-section h3 {
            color: #333;
            font-size: 20px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #667eea;
        }
        
        .token-info {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .token-badge {
            background: #e3f2fd;
            color: #1976d2;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
        }
        
        .token-badge.warning {
            background: #fff3e0;
            color: #f57c00;
        }
        
        @media (max-width: 768px) {
            .profile-card {
                flex-direction: column;
                text-align: center;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>👤 用户信息</h1>
            <a href="logout.php" class="logout-btn">退出登录</a>
        </div>
        
        <div class="profile-card">
            <div class="avatar">
                <?php if ($avatarUrl): ?>
                    <img src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="头像">
                <?php else: ?>
                    👤
                <?php endif; ?>
            </div>
            <div class="profile-info">
                <h2><?php echo htmlspecialchars($displayName); ?></h2>
                <p class="email">📧 <?php echo htmlspecialchars($email); ?></p>
                <p class="user-id">ID: <?php echo htmlspecialchars($userId); ?></p>
            </div>
        </div>
        
        <div class="info-section">
            <h3>📋 用户详细信息</h3>
            <div class="info-grid">
                <?php
                $labels = [
                    'sub' => '用户唯一标识',
                    'name' => '姓名',
                    'given_name' => '名',
                    'family_name' => '姓',
                    'nickname' => '昵称',
                    'preferred_username' => '首选用户名',
                    'email' => '邮箱',
                    'email_verified' => '邮箱已验证',
                    'phone_number' => '电话号码',
                    'phone_number_verified' => '电话已验证',
                    'address' => '地址',
                    'locale' => '语言/地区',
                    'zoneinfo' => '时区',
                    'updated_at' => '更新时间',
                    'birthdate' => '生日',
                    'gender' => '性别',
                    'website' => '网站',
                    'picture' => '头像URL',
                    'profile' => '个人资料URL',
                ];
                
                foreach ($labels as $key => $label) {
                    if (isset($user[$key])) {
                        $value = $user[$key];
                        if (is_bool($value)) {
                            $value = $value ? '是' : '否';
                        } elseif (is_array($value)) {
                            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                        } elseif ($key === 'updated_at' && is_numeric($value)) {
                            $value = formatTimestamp($value);
                        }
                        echo '<div class="info-item">';
                        echo '<div class="info-label">' . htmlspecialchars($label) . '</div>';
                        echo '<div class="info-value">' . htmlspecialchars($value) . '</div>';
                        echo '</div>';
                    }
                }
                ?>
            </div>
        </div>
        
        <div class="info-section">
            <h3>🔧 OIDC 声明 (Claims)</h3>
            <div class="info-grid">
                <?php
                foreach ($user as $key => $value) {
                    if (!isset($labels[$key])) {
                        if (is_bool($value)) {
                            $displayValue = $value ? '是' : '否';
                        } elseif (is_array($value)) {
                            $displayValue = json_encode($value, JSON_UNESCAPED_UNICODE);
                        } elseif (is_numeric($value)) {
                            $displayValue = $value;
                        } else {
                            $displayValue = htmlspecialchars($value);
                        }
                        echo '<div class="info-item">';
                        echo '<div class="info-label">' . htmlspecialchars($key) . '</div>';
                        echo '<div class="info-value">' . $displayValue . '</div>';
                        echo '</div>';
                    }
                }
                ?>
            </div>
        </div>
        
        <div class="token-section">
            <h3>🔑 Token 信息</h3>
            <div class="token-info">
                <div class="token-badge">
                    ✓ Access Token: 已获取
                </div>
                <?php if (isset($_SESSION['id_token'])): ?>
                    <div class="token-badge">
                        ✓ ID Token: 已获取
                    </div>
                <?php endif; ?>
                <?php if (isset($_SESSION['refresh_token'])): ?>
                    <div class="token-badge">
                        ✓ Refresh Token: 已获取
                    </div>
                <?php endif; ?>
                <?php if (isset($_SESSION['token_expires'])): ?>
                    <div class="token-badge warning">
                        ⏰ 过期时间: <?php echo date('Y-m-d H:i:s', $_SESSION['token_expires']); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
