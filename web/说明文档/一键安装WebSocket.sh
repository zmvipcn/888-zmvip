#!/bin/bash

# WebSocket自动化安装脚本
# 用于在Linux服务器上快速安装和配置WebSocket服务
# 支持多PHP版本支持

echo "=========================================="
echo "  888 WebSocket 安装脚本"
echo "=========================================="
echo ""

# 设置颜色
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

# 获取当前目录
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

echo -e "${YELLOW}[1/6] 检查PHP环境...${NC}"

# 查找PHP（优先找高版本）
PHP_CMD=""
for php_ver in php85 php8.5 php84 php8.4 php83 php8.3 php82 php8.2 php81 php8.1 php80 php8.0 php; do
    if command -v "$php_ver" &> /dev/null; then
        PHP_CMD="$php_ver"
        break
    fi
done

if [ -z "$PHP_CMD" ]; then
    echo -e "${RED}✗ 未找到PHP，请先安装PHP${NC}"
    exit 1
fi

# 获取PHP版本
PHP_VERSION=$($PHP_CMD -v 2>/dev/null | head -n 1 | cut -d " " -f 2)
echo -e "${GREEN}✓ 找到PHP: $PHP_CMD (版本: $PHP_VERSION)${NC}"

# 检查是否有多个PHP版本
echo ""
echo -e "${BLUE}检测到的PHP版本:${NC}"
for php_ver in php85 php8.5 php84 php8.4 php83 php8.3 php82 php8.2 php81 php8.1 php80 php8.0 php; do
    if command -v "$php_ver" &> /dev/null; then
        ver=$($php_ver -v 2>/dev/null | head -n 1 | cut -d " " -f 2)
        echo "  - $php_ver: $ver"
    fi
done

echo ""
echo -e "${YELLOW}[2/6] 检查Composer...${NC}"

# 检查Composer
COMPOSER_CMD=""
if command -v composer &> /dev/null; then
    COMPOSER_CMD="composer"
elif command -v composer.phar &> /dev/null; then
    COMPOSER_CMD="php composer.phar"
elif [ -f composer.phar ]; then
    COMPOSER_CMD="$PHP_CMD composer.phar"
fi

if [ -n "$COMPOSER_CMD" ]; then
    echo -e "${GREEN}✓ Composer已找到${NC}"
else
    echo -e "${YELLOW}! Composer未找到，正在尝试安装...${NC}"
    curl -sS https://getcomposer.org/installer | $PHP_CMD
    if [ -f composer.phar ]; then
        COMPOSER_CMD="$PHP_CMD composer.phar"
        echo -e "${GREEN}✓ Composer安装成功${NC}"
    else
        echo -e "${RED}✗ Composer安装失败${NC}"
        exit 1
    fi
fi

echo ""
echo -e "${YELLOW}[3/6] 安装Workerman...${NC}"

# 尝试使用Composer安装（忽略平台限制）
echo "正在使用Composer安装Workerman..."
$COMPOSER_CMD require workerman/workerman --ignore-platform-reqs -q

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ Workerman安装成功${NC}"
else
    echo -e "${YELLOW}! Composer安装失败，尝试使用Git...${NC}"
    
    # 尝试Git安装
    if command -v git &> /dev/null; then
        rm -rf vendor/workerman
        git clone --depth 1 https://github.com/walkor/Workerman.git vendor/workerman
        if [ $? -eq 0 ]; then
            echo -e "${GREEN}✓ Workerman通过Git安装成功${NC}"
        else
            echo -e "${RED}✗ Git安装失败${NC}"
            exit 1
        fi
    else
        echo -e "${RED}✗ Git未安装，请手动安装Workerman${NC}"
        exit 1
    fi
fi

echo ""
echo -e "${YELLOW}[4/6] 检查Workerman...${NC}"

if [ -d "vendor/workerman" ] || [ -f "vendor/workerman/Worker.php" ]; then
    echo -e "${GREEN}✓ Workerman已就绪${NC}"
else
    echo -e "${RED}✗ Workerman安装失败${NC}"
    exit 1
fi

echo ""
echo -e "${YELLOW}[5/6] 创建必要目录...${NC}"

mkdir -p runtime/websocket_queue
mkdir -p runtime
chmod -R 755 runtime
echo -e "${GREEN}✓ 目录创建成功${NC}"

echo ""
echo -e "${YELLOW}[6/6] 配置防火墙和启动服务...${NC}"

# 检测并配置防火墙
if command -v firewall-cmd &> /dev/null; then
    echo "检测到firewalld，正在配置..."
    firewall-cmd --zone=public --add-port=8282/tcp --permanent -q
    firewall-cmd --reload -q
    echo -e "${GREEN}✓ firewalld已配置（8282端口已开放）${NC}"
elif command -v ufw &> /dev/null; then
    echo "检测到ufw，正在配置..."
    ufw allow 8282/tcp -q
    echo -e "${GREEN}✓ ufw已配置（8282端口已开放）${NC}"
else
    echo -e "${YELLOW}! 未检测到firewalld或ufw，请手动开放8282端口${NC}"
fi

echo ""
echo "正在启动WebSocket服务..."

# 停止旧服务
cd public
if [ -f ws_server.php ]; then
    echo "正在停止旧的WebSocket服务..."
    $PHP_CMD ws_server.php stop -q 2>/dev/null
    sleep 2
fi

# 启动新服务
echo "正在使用 $PHP_CMD 启动WebSocket服务（守护进程模式）..."
$PHP_CMD ws_server.php start -d

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ WebSocket服务启动成功${NC}"
else
    echo -e "${YELLOW}! WebSocket服务启动可能遇到问题，请检查日志${NC}"
fi

cd ..

echo ""
echo "=========================================="
echo -e "${GREEN}安装完成！${NC}"
echo "=========================================="
echo ""
echo "WebSocket服务信息："
echo "  - PHP版本: $PHP_VERSION"
echo "  - PHP命令: $PHP_CMD"
echo "  - 监听端口: 8282"
echo "  - 服务状态: 运行中"
echo ""
echo "常用命令："
echo "  查看状态: cd public && $PHP_CMD ws_server.php status"
echo "  查看日志: tail -f runtime/websocket.log"
echo "  停止服务: cd public && $PHP_CMD ws_server.php stop"
echo "  重启服务: cd public && $PHP_CMD ws_server.php restart"
echo ""
echo "注意："
echo "  1. 请确保云服务器安全组已开放8282端口"
echo "  2. 详细使用说明请查看：说明文档/WebSocket实时消息推送-完整安装说明.md"
echo "  3. APP端会自动尝试连接WebSocket"
echo "  4. Token认证需要根据实际情况修改ws_server.php中的verifyToken函数"
echo ""
