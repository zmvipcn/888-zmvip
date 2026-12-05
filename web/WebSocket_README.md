# WebSocket 安装和配置指南

## 一、服务器环境要求

- PHP 7.0+（推荐PHP 8.0+）
- pcntl扩展（必须）
- posix扩展（推荐）
- event扩展（推荐，用于更高性能）

## 二、安装步骤

### 1. 在Linux服务器上登录

```bash
ssh your-server
```

### 2. 进入网站目录

```bash
cd /www/wwwroot/888.zmvip.cn
```

### 3. 检查PHP环境

```bash
php --version
```

### 4. 安装Workerman

```bash
composer require workerman/workerman
```

如果没有composer，先安装composer：

```bash
curl -sS https://getcomposer.org/installer | php
mv composer.phar /usr/local/bin/composer
chmod +x /usr/local/bin/composer
```

### 5. 检查PHP扩展

```bash
php -m | grep pcntl
php -m | grep posix
php -m | grep event
```

如果缺少event扩展，可以安装：

```bash
# CentOS/RHEL
yum install php-event

# Ubuntu/Debian
apt-get install php-event

# 或者通过pecl安装
pecl install event
```

## 三、启动WebSocket服务器

### 方式一：调试模式启动

```bash
cd /www/wwwroot/888.zmvip.cn/public
php ws_server.php start
```

### 方式二：守护进程模式启动（推荐生产环境）

```bash
cd /www/wwwroot/888.zmvip.cn/public
php ws_server.php start -d
```

### 方式三：停止服务器

```bash
cd /www/wwwroot/888.zmvip.cn/public
php ws_server.php stop
```

### 方式四：查看服务器状态

```bash
cd /www/wwwroot/888.zmvip.cn/public
php ws_server.php status
```

## 四、防火墙配置

### 开放8282端口

```bash
# CentOS/RHEL (firewalld)
firewall-cmd --zone=public --add-port=8282/tcp --permanent
firewall-cmd --reload

# Ubuntu/Debian (ufw)
ufw allow 8282/tcp

# 或者使用iptables
iptables -I INPUT -p tcp --dport 8282 -j ACCEPT
service iptables save
```

## 五、Nginx反向代理配置（可选，推荐使用）

在Nginx配置文件中添加：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    
    # WebSocket代理
    location /ws {
        proxy_pass http://127.0.0.1:8282;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        
        # 超时设置
        proxy_connect_timeout 7d;
        proxy_send_timeout 7d;
        proxy_read_timeout 7d;
    }
}
```

重启Nginx：

```bash
nginx -t && nginx -s reload
```

## 六、使用Supervisor管理进程（推荐生产环境）

### 1. 安装Supervisor

```bash
# CentOS/RHEL
yum install supervisor

# Ubuntu/Debian
apt-get install supervisor
```

### 2. 创建配置文件

创建 `/etc/supervisor/conf.d/websocket.conf`：

```ini
[program:websocket]
command=/usr/bin/php /www/wwwroot/888.zmvip.cn/public/ws_server.php start
directory=/www/wwwroot/888.zmvip.cn/public
autostart=true
autorestart=true
user=www
redirect_stderr=true
stdout_logfile=/www/wwwroot/888.zmvip.cn/runtime/websocket.log
```

### 3. 启动服务

```bash
supervisorctl reread
supervisorctl update
supervisorctl start websocket
```

### 4. 查看状态

```bash
supervisorctl status
```

## 七、日志查看

### WebSocket服务器日志

```bash
tail -f /www/wwwroot/888.zmvip.cn/runtime/websocket.log
```

### Workerman日志

```bash
tail -f /www/wwwroot/888.zmvip.cn/public/workerman.log
```

## 八、测试WebSocket

### 使用浏览器控制台测试

```javascript
const ws = new WebSocket('ws://your-domain.com:8282');

ws.onopen = function() {
    console.log('连接成功');
    ws.send(JSON.stringify({
        type: 'auth',
        token: 'your-token-here'
    }));
};

ws.onmessage = function(event) {
    console.log('收到消息:', event.data);
};

ws.onclose = function() {
    console.log('连接关闭');
};

ws.onerror = function(error) {
    console.log('连接错误:', error);
};
```

### 使用在线工具测试

- https://www.piesocket.com/websocket-tester
- https://websocketking.com/

## 九、常见问题

### 1. 端口被占用

```bash
# 查看端口占用
netstat -tlnp | grep 8282

# 或者
lsof -i :8282

# 杀掉占用端口的进程
kill -9 <PID>
```

### 2. 权限问题

确保文件和目录权限正确：

```bash
chown -R www:www /www/wwwroot/888.zmvip.cn
chmod -R 755 /www/wwwroot/888.zmvip.cn
```

### 3. PHP版本问题

Workerman需要PHP 7.0+，如果版本过低请升级PHP。

### 4. 连接超时

检查：
- 防火墙是否开放8282端口
- 云服务器安全组是否开放8282端口
- Nginx配置是否正确

## 十、APP端配置

APP端会自动尝试连接WebSocket：
- 连接地址：`ws://your-domain.com:8282`
- 如果连接失败，会自动降级使用轮询机制
- 无需额外配置

## 十一、消息推送集成

后端消息发送时会自动尝试通过WebSocket推送：
- 如果WebSocket服务器未运行，消息会记录到日志
- 可以通过日志查看推送记录：`/www/wwwroot/888.zmvip.cn/runtime/websocket.log`

---

**注意**：安装和配置完成后，请确保：
1. Workerman已正确安装
2. WebSocket服务器已启动
3. 防火墙端口已开放
4. APP能正常连接WebSocket
