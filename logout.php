<?php
/**
 * 注销页面
 * 清除会话并重定向到登录页面
 */

session_start();

// 清除所有会话变量
$_SESSION = array();

// 删除会话cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 42000, '/');
}

// 销毁会话
session_destroy();

// 重定向到登录页面
header('Location: login.php');
exit;
