# WebSocket实时消息推送 - 完整安装说明

## 📋 目录

- [一、功能概述](#一功能概述)
- [二、环境要求](#二环境要求)
- [三、快速安装（推荐）](#三快速安装推荐)
- [四、手动安装步骤](#四手动安装步骤)
- [五、服务管理](#五服务管理)
- [六、常见问题](#六常见问题)
- [七、APP端配置](#七app端配置)
- [八、架构说明](#八架构说明)

---

## 一、功能概述

### 实现的功能

1. ✅ **实时消息推送** - 好友发送消息即时接收
2. ✅ **离线消息队列** - 用户上线后自动推送离线消息
3. ✅ **自动降级机制** - WebSocket失败自动使用轮询
4. ✅ **心跳保活** - 保持连接活跃
5. ✅ **自动重连** - 连接断开自动重连
6. ✅ **详细日志** - 便于调试和监控

### 文件说明

| 文件 | 说明 |
|------|------|
| `app/WebSocketHelper.php` | 消息推送工具类（API调用） |
| `public/ws_server.php` | WebSocket服务器 |
| `install_websocket.sh` | 一键安装脚本 |
| `说明文档/WebSocket实时消息推送-完整安装说明.md` | 本文档 |

---

## 二、环境要求

### 服务器要求

- **操作系统**: Linux（推荐CentOS/Ubuntu）
- **PHP版本**: 7.0+（推荐8.0+）
- **PHP扩展**:
  - ✅ pcntl（必须）
  - ✅ posix（推荐）
  - ✅ event（推荐，高性能）
- **内存**: 最少128MB
- **端口**: 需要开放8282端口

### PHP版本支持

脚本会自动检测并使用以下PHP版本（按优先级）：
- php85 / php8.5
- php84 / php8.4
- php83 / php8.3
- php82 / php8.2
- php81 / php8.1
- php80 / php8.0
- php（默认）

---

## 三、快速安装（推荐）

### 3.1 使用一键安装脚本

```bash
# 1. 进入网站目录
cd /www/wwwroot/888.zmvip.cn

# 2. 给脚本添加执行权限
chmod +x install_websocket.sh

# 3. 运行安装脚本
./install_websocket.sh
```

### 3.2 脚本会自动完成

- ✅ 检查PHP环境（自动找到PHP8.5）
- ✅ 检查并安装Composer
- ✅ 安装Workerman（优先Composer，失败则用Git）
- ✅ 创建必要的目录
- ✅ 配置防火墙（开放8282端口）
- ✅ 启动WebSocket服务（守护进程模式）

### 3.3 安装完成后显示

```
==========================================
  安装完成！
==========================================

WebSocket服务信息：
  - PHP版本: 8.5.x
  - PHP命令: php8.5
  - 监听端口: 8282
  - 服务状态: 运行中

常用命令：
  查看状态: cd public && php8.5 ws_server.php status
  查看日志: tail -f runtime/websocket.log
  停止服务: cd public && php8.5 ws_server.php stop
  重启服务: cd public && php8.5 ws_server.php restart
```

---

## 四、手动安装步骤

如果一键脚本遇到问题，可以按以下步骤手动安装。

### 4.1 检查PHP版本

```bash
# 查看可用的PHP版本
which php85
which php8.5
which php84
which php8.4
# ...以此类推

# 查看PHP版本详情
php8.5 -v
```

### 4.2 安装Workerman

#### 方式一：使用Composer（推荐）

```bash
cd /www/wwwroot/888.zmvip.cn

# 安装Workerman（忽略平台限制）
composer require workerman/workerman --ignore-platform-reqs
```

#### 方式二：使用Git

```bash
cd /www/wwwroot/888.zmvip.cn

# 克隆Workerman仓库
git clone --depth 1 https://github.com/walkor/Workerman.git vendor/workerman
```

### 4.3 创建必要目录

```bash
cd /www/wwwroot/888.zmvip.cn

# 创建消息队列目录
mkdir -p runtime/websocket_queue
mkdir -p runtime

# 设置权限
chmod -R 755 runtime
```

### 4.4 配置防火墙

#### CentOS/RHEL（firewalld）

```bash
# 开放8282端口
firewall-cmd --zone=public --add-port=8282/tcp --permanent

# 重载防火墙
firewall-cmd --reload

# 查看开放的端口
firewall-cmd --list-ports
```

#### Ubuntu/Debian（ufw）

```bash
# 开放8282端口
ufw allow 8282/tcp

# 查看防火墙状态
ufw status
```

#### 使用iptables

```bash
# 开放8282端口
iptables -I INPUT -p tcp --dport 8282 -j ACCEPT

# 保存规则
service iptables save
```

### 4.5 启动WebSocket服务

```bash
cd /www/wwwroot/888.zmvip.cn/public

# 停止旧服务（如果有）
php8.5 ws_server.php stop

# 等待2秒
sleep 2

# 启动新服务（守护进程模式）
php8.5 ws_server.php start -d
```

---

## 五、服务管理

### 5.1 常用命令

```bash
# 进入public目录
cd /www/wwwroot/888.zmvip.cn/public

# 查看服务状态
php8.5 ws_server.php status

# 查看实时日志
tail -f /www/wwwroot/888.zmvip.cn/runtime/websocket.log

# 停止服务
php8.5 ws_server.php stop

# 重启服务
php8.5 ws_server.php restart

# 重新加载（不中断连接）
php8.5 ws_server.php reload
```

### 5.2 使用Supervisor管理（推荐生产环境）

#### 安装Supervisor

```bash
# CentOS/RHEL
yum install supervisor

# Ubuntu/Debian
apt-get install supervisor
```

#### 创建配置文件

创建 `/etc/supervisor/conf.d/websocket.conf`：

```ini
[program:websocket]
command=/usr/bin/php8.5 /www/wwwroot/888.zmvip.cn/public/ws_server.php start
directory=/www/wwwroot/888.zmvip.cn/public
autostart=true
autorestart=true
user=www
redirect_stderr=true
stdout_logfile=/www/wwwroot/888.zmvip.cn/runtime/websocket.log
```

#### 启动服务

```bash
# 重新读取配置
supervisorctl reread

# 更新服务
supervisorctl update

# 启动WebSocket服务
supervisorctl start websocket

# 查看状态
supervisorctl status
```

---

## 六、常见问题

### 6.1 PHP版本问题

**问题**: 脚本显示的PHP版本不是8.5

**解决方案**:

```bash
# 1. 查看系统中有哪些PHP版本
ls /usr/bin/php*
ls /www/server/php/*/bin/php

# 2. 直接使用php8.5启动
cd /www/wwwroot/888.zmvip.cn/public
php8.5 ws_server.php start -d

# 3. 如果php8.5命令不存在，创建软链接
ln -s /www/server/php/85/bin/php /usr/bin/php8.5
```

### 6.2 Workerman安装失败

**问题**: Composer安装Workerman失败

**解决方案**: 使用Git安装

```bash
cd /www/wwwroot/888.zmvip.cn
rm -rf vendor/workerman
git clone --depth 1 https://github.com/walkor/Workerman.git vendor/workerman
```

### 6.3 端口被占用

**问题**: 启动时提示8282端口被占用

**解决方案**:

```bash
# 查看端口占用
netstat -tlnp | grep 8282
# 或者
lsof -i :8282

# 杀掉占用端口的进程
kill -9 <PID>

# 然后重新启动
cd /www/wwwroot/888.zmvip.cn/public
php8.5 ws_server.php start -d
```

### 6.4 连接超时

**问题**: APP无法连接WebSocket

**检查清单**:

1. ✅ 云服务器安全组是否开放8282端口？
2. ✅ 服务器防火墙是否开放8282端口？
3. ✅ WebSocket服务是否正在运行？
4. ✅ 查看日志：`tail -f runtime/websocket.log`

### 6.5 Token认证

**问题**: 需要根据实际认证方式修改Token验证

**解决方案**:

编辑 `public/ws_server.php` 中的 `verifyToken()` 函数：

```php
function verifyToken($token) {
    try {
        // 方式1: 从数据库查询
        $user = Db::table('users')->where('token', $token)->find();
        if ($user) return $user['id'];
        
        // 方式2: 从缓存查询
        $userId = Cache::get('token_' . $token);
        if ($userId) return $userId;
        
        // 方式3: 使用ThinkPHP的Auth
        // 需要根据您的实际认证方式实现
        
        return null;
    } catch (\Exception $e) {
        logMessage("Token验证异常: " . $e->getMessage());
        return null;
    }
}
```

---

## 七、APP端配置

### 7.1 APP端已完成

✅ APP端已完全实现WebSocket功能，无需额外配置！

### 7.2 功能特性

- ✅ 自动连接WebSocket
- ✅ 实时接收新消息
- ✅ 连接失败自动降级使用轮询
- ✅ 心跳保活（每30秒）
- ✅ 自动重连（断开后5秒）

### 7.3 相关文件

| 文件 | 说明 |
|------|------|
| `WebSocketManager.java` | WebSocket连接管理器 |
| `WebSocketMessage.java` | WebSocket消息模型 |
| `ChatActivity.java` | 聊天页面（已集成WebSocket） |

---

## 八、架构说明

### 8.1 消息流程

```
用户A发送消息
    ↓
API保存到数据库
    ↓
加入消息队列（runtime/websocket_queue/）
    ↓
WebSocket服务器监控队列（每100ms）
    ↓
用户B在线？ → 是 → 推送给用户B
    ↓ 否
消息保留在队列，用户B上线后推送
```

### 8.2 文件队列机制

- **优点**:
  - 解耦API和WebSocket服务器
  - 消息不丢失
  - 支持离线消息
  - 简单可靠

- **目录结构**:
  ```
  runtime/
  ├── websocket.log          # WebSocket服务器日志
  ├── websocket_helper.log   # WebSocketHelper日志
  └── websocket_queue/       # 消息队列目录
      ├── msg_1234567890_1234.json
      └── msg_1234567891_5678.json
  ```

### 8.3 降级机制

```
APP启动
    ↓
尝试连接WebSocket
    ↓
连接成功？ → 是 → 使用WebSocket实时接收
    ↓ 否
使用轮询（每10秒刷新）
    ↓
后台持续尝试连接WebSocket
    ↓
连接成功后自动切换到WebSocket
```

---

## 九、测试验证

### 9.1 测试WebSocket连接

使用在线工具测试：
- https://www.piesocket.com/websocket-tester
- https://websocketking.com/

连接地址：`ws://your-domain.com:8282`

### 9.2 查看日志

```bash
# 实时查看WebSocket日志
tail -f /www/wwwroot/888.zmvip.cn/runtime/websocket.log

# 查看WebSocketHelper日志
tail -f /www/wwwroot/888.zmvip.cn/runtime/websocket_helper.log
```

### 9.3 测试消息推送

1. 用户A登录APP
2. 用户B登录APP
3. 用户A给用户B发消息
4. 用户B应该能即时收到消息

---

## 十、附录

### 10.1 相关文件位置

```
/www/wwwroot/888.zmvip.cn/
├── app/
│   └── WebSocketHelper.php          # 消息推送工具类
├── public/
│   └── ws_server.php                # WebSocket服务器
├── install_websocket.sh             # 一键安装脚本
├── WebSocket_README.md              # 旧版README
└── 说明文档/
    └── WebSocket实时消息推送-完整安装说明.md  # 本文档
```

### 10.2 联系支持

如遇到问题，请查看：
1. 日志文件：`runtime/websocket.log`
2. 本文档的"常见问题"章节
3. Workerman官方文档：https://www.workerman.net/

---

**文档版本**: 1.0  
**最后更新**: 2026-04-01
