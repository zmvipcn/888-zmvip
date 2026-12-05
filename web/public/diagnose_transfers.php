<?php
// 诊断脚本 - 捕获资金管理页面的具体错误
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

echo "<h2>资金管理页面诊断</h2>\n";

// 测试1: 检查Transfers.php语法
echo "<h3>1. PHP语法检查</h3>\n";
$file = __DIR__ . '/../app/controller/Transfers.php';
$output = shell_exec("php -l \"$file\" 2>&1");
echo "<pre>$output</pre>";

// 测试2: 检查关键依赖类是否存在
echo "<h3>2. 依赖类检查</h3>\n";
$classes = [
    'app\\controller\\Transfers' => '/../app/controller/Transfers.php',
    'app\\service\\NetValueService' => '/../app/service/NetValueService.php',
    'app\\middleware\\Auth' => '/../app/middleware/Auth.php',
    'app\\BaseController' => '/../app/BaseController.php'
];

foreach ($classes as $class => $path) {
    $fullPath = __DIR__ . $path;
    if (file_exists($fullPath)) {
        echo "✓ $class - 存在 (" . filesize($fullPath) . " bytes)<br>";
    } else {
        echo "✗ $class - <strong>不存在!</strong><br>";
    }
}

// 测试3: 尝试加载Transfers类
echo "<h3>3. 类加载测试</h3>\n";
try {
    require_once __DIR__ . '/../vendor/autoload.php';
    
    // 初始化ThinkPHP框架（简化版）
    $app = new \think\App();
    $app->initialize();
    
    echo "✓ ThinkPHP框架初始化成功<br>";
    
    // 尝试实例化Transfers控制器（不执行方法）
    use app\controller\Transfers;
    echo "✓ Transfers类可以正常引入<br>";
    
} catch (\Throwable $e) {
    echo "✗ 错误: " . get_class($e) . "<br>";
    echo "<pre>" . $e->getMessage() . "\n\n" . $e->getTraceAsString() . "</pre>";
}

// 测试4: 数据库连接测试
echo "<h3>4. 数据库连接测试</h3>\n";
try {
    $pdo = new PDO(
        'mysql:host=localhost;dbname=888_zmvip_cn;charset=utf8mb4',
        '888_zmvip_cn',
        'YOUR_DB_PASSWORD'
    );
    echo "✓ 数据库连接成功<br>";
    
    // 检查products表结构
    $stmt = $pdo->query("DESCRIBE products");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "✓ products表存在，字段数: " . count($columns) . "<br>";
    
    // 检查can_disable字段
    $hasCanDisable = false;
    foreach ($columns as $col) {
        if ($col['Field'] === 'can_disable') {
            $hasCanDisable = true;
            break;
        }
    }
    echo ($hasCanDisable ? "✓" : "✗") . " can_disable字段" . ($hasCanDisable ? "存在" : "不存在") . "<br>";
    
} catch (Exception $e) {
    echo "✗ 数据库错误: " . $e->getMessage() . "<br>";
}

echo "<h3>诊断完成</h3>\n";
?>
