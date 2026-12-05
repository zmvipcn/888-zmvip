<?php
require 'vendor/autoload.php';

use app\controller\admin\Users;
use think\facade\View;

// 创建Users控制器实例
$usersController = new Users();

// 调用view方法，传入用户ID 1000
$response = $usersController->view(1000);

// 输出响应
var_dump($response);
