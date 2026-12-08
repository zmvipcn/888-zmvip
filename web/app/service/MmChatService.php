<?php
declare(strict_types=1);

namespace app\service;

use app\model\Users as UserModel;
use think\facade\Db;
use think\facade\Session;
use Throwable;

class MmChatService
{
    private MmOpenApiService $api;
    private MmAuthService $auth;

    public function __construct(?MmOpenApiService $api = null, ?MmAuthService $auth = null)
    {
        $this->api = $api ?? new MmOpenApiService();
        $this->auth = $auth ?? new MmAuthService($this->api);
    }

    public function token(): string
    {
        return (string) Session::get('mm_token', '');
    }

    public function uidForLocal(int $localId): int
    {
        if ($localId <= 0) {
            return 0;
        }
        $uid = Db::table('users')->where('id', $localId)->value('mm_uid');
        return (int) ($uid ?: $localId);
    }

    public function localForUid(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        $id = Db::table('users')->where('mm_uid', $uid)->value('id');
        if ($id) {
            return (int) $id;
        }
        $row = Db::table('users')->where('id', $uid)->find();
        if ($row) {
            if (empty($row['mm_uid'])) {
                Db::table('users')->where('id', $uid)->update(['mm_uid' => $uid]);
            }
            return $uid;
        }
        $mmUser = $this->api->user($uid);
        if (is_array($mmUser)) {
            $user = $this->auth->ensureUserByMm($mmUser);
            if ($user) {
                return (int) $user->id;
            }
        }
        return 0;
    }

    public function ensureConversation(int $localUserId, int $friendLocalId, string $token): ?array
    {
        $myUid = $this->uidForLocal($localUserId);
        $peerUid = $this->uidForLocal($friendLocalId);
        if ($myUid <= 0 || $peerUid <= 0 || $myUid === $peerUid) {
            return null;
        }
        $result = $this->api->direct($token, $peerUid);
        if (($result['ok'] ?? false) !== true || !is_array($result['data'] ?? null)) {
            return null;
        }
        return $result['data'];
    }

    public function syncFriends(int $localUserId, string $token): array
    {
        if ($token === '') {
            return [];
        }
        $result = $this->api->friends($token);
        if (($result['ok'] ?? false) !== true || !is_array($result['data'] ?? null)) {
            return [];
        }

        $friends = [];
        foreach ($result['data'] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $user = $this->auth->ensureUserByMm($item);
            if (!$user) {
                continue;
            }
            try {
                $this->auth->syncUser($user, $item);
            } catch (Throwable $e) {
            }
            $friendLocalId = (int) $user->id;
            $this->upsertFriendship($localUserId, $friendLocalId, (string) ($item['remark'] ?? ''));
            $this->upsertFriendship($friendLocalId, $localUserId, '');
            $friends[] = $item;
        }
        return $friends;
    }

    private function upsertFriendship(int $userId, int $friendId, string $remark = ''): void
    {
        if ($userId <= 0 || $friendId <= 0 || $userId === $friendId) {
            return;
        }
        $row = Db::table('user_friends')->where('user_id', $userId)->where('friend_id', $friendId)->find();
        $now = date('Y-m-d H:i:s');
        if ($row) {
            if ($row['status'] !== 'accepted') {
                Db::table('user_friends')->where('id', (int) $row['id'])->update([
                    'status'     => 'accepted',
                    'updated_at' => $now,
                ]);
            }
            return;
        }
        try {
            Db::table('user_friends')->insert([
                'user_id'    => $userId,
                'friend_id'  => $friendId,
                'status'     => 'accepted',
                'remark'     => $remark !== '' ? mb_substr($remark, 0, 255) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $e) {
        }
    }

    public function friendList(int $localUserId): array
    {
        $token = $this->token();
        $mmFriends = $this->syncFriends($localUserId, $token);

        $conversationMap = [];
        if ($token !== '') {
            $convResult = $this->api->conversations($token);
            if (($convResult['ok'] ?? false) === true && is_array($convResult['data'] ?? null)) {
                foreach ($convResult['data'] as $conv) {
                    if (!is_array($conv) || ($conv['type'] ?? '') !== 'direct') {
                        continue;
                    }
                    $peerUid = (int) ($conv['peer']['uid'] ?? 0);
                    if ($peerUid > 0) {
                        $conversationMap[$peerUid] = $conv;
                    }
                }
            }
        }

        $relations = Db::table('user_friends')
            ->where(function ($query) use ($localUserId) {
                $query->where('user_id', $localUserId)->whereOr('friend_id', $localUserId);
            })
            ->where('status', 'accepted')
            ->order('created_at', 'desc')
            ->select()
            ->toArray();

        $friendIds = [];
        $remarks = [];
        foreach ($relations as $rel) {
            $friendId = (int) ($rel['user_id'] == $localUserId ? $rel['friend_id'] : $rel['user_id']);
            if ($friendId <= 0 || $friendId === $localUserId || isset($friendIds[$friendId])) {
                continue;
            }
            $friendIds[$friendId] = $friendId;
            $remarks[$friendId] = (string) ($rel['remark'] ?? '');
        }

        $data = [];
        if (!empty($friendIds)) {
            $friends = Db::table('users')->whereIn('id', array_values($friendIds))->select()->toArray();
            foreach ($friends as $friend) {
                $friendId = (int) $friend['id'];
                $uid = $this->uidForLocal($friendId);
                $conv = $conversationMap[$uid] ?? null;

                $unreadCount = 0;
                $lastMessageTime = '';
                $lastMessageContent = '';
                if (is_array($conv)) {
                    $unreadCount = (int) ($conv['unread_count'] ?? 0);
                    $last = is_array($conv['last_message'] ?? null) ? $conv['last_message'] : null;
                    if ($last) {
                        $lastMessageTime = $this->formatTime((string) ($last['created_at'] ?? ''));
                        $lastMessageContent = $this->previewContent((string) ($last['type'] ?? 'text'), (string) ($last['content'] ?? ''));
                    }
                } else {
                    $unreadCount = (int) Db::table('chat_messages')
                        ->where('from_user_id', $friendId)
                        ->where('to_user_id', $localUserId)
                        ->where('is_read', 0)
                        ->count();
                    $lastMessage = Db::table('chat_messages')
                        ->where(function ($query) use ($localUserId, $friendId) {
                            $query->where('from_user_id', $localUserId)->where('to_user_id', $friendId);
                        })
                        ->whereOr(function ($query) use ($localUserId, $friendId) {
                            $query->where('from_user_id', $friendId)->where('to_user_id', $localUserId);
                        })
                        ->order('created_at', 'desc')
                        ->find();
                    if ($lastMessage) {
                        $lastMessageTime = (string) $lastMessage['created_at'];
                        $lastMessageContent = $this->previewContent((string) ($lastMessage['message_type'] ?? 'text'), (string) ($lastMessage['content'] ?? ''));
                    }
                }

                $data[] = [
                    'id'              => $friendId,
                    'username'        => $friend['username'],
                    'realName'        => $friend['real_name'] ?? '',
                    'avatar'          => $friend['avatar'] ?? '',
                    'phone'           => $friend['phone'] ?? '',
                    'email'           => $friend['email'] ?? '',
                    'signature'       => $friend['signature'] ?? '',
                    'remark'          => $remarks[$friendId] ?? '',
                    'status'          => $lastMessageContent,
                    'unreadCount'     => $unreadCount,
                    'lastMessageTime' => $lastMessageTime,
                    'createdAt'       => date('Y-m-d H:i:s'),
                ];
            }
        }

        $currentUser = Db::table('users')
            ->where('id', $localUserId)
            ->field('id, username, real_name, avatar, phone, email, created_at')
            ->find();
        if ($currentUser) {
            array_unshift($data, [
                'id'              => (int) $currentUser['id'],
                'username'        => $currentUser['username'],
                'realName'        => $currentUser['real_name'] ?? '',
                'avatar'          => $currentUser['avatar'] ?? '',
                'phone'           => $currentUser['phone'] ?? '',
                'email'           => $currentUser['email'] ?? '',
                'status'          => '',
                'unreadCount'     => 0,
                'lastMessageTime' => '',
                'createdAt'       => $currentUser['created_at'] ?? date('Y-m-d H:i:s'),
                'isSelf'          => true,
            ]);
        }

        return $data;
    }

    public function getMessages(int $localUserId, int $friendLocalId, int $lastId = 0): array
    {
        $token = $this->token();
        if ($token === '') {
            return $this->localMessages($localUserId, $friendLocalId, $lastId, false);
        }

        $conv = $this->ensureConversation($localUserId, $friendLocalId, $token);
        if (!$conv) {
            return $this->localMessages($localUserId, $friendLocalId, $lastId, true);
        }
        $convId = (int) ($conv['id'] ?? 0);

        $result = $this->api->messages($token, $convId, 0, 100);
        $maxMmId = 0;
        if (($result['ok'] ?? false) === true && is_array($result['data'] ?? null)) {
            foreach ($result['data'] as $mmMessage) {
                if (!is_array($mmMessage)) {
                    continue;
                }
                $this->importMessage($mmMessage, $localUserId, $friendLocalId);
                $maxMmId = max($maxMmId, (int) ($mmMessage['id'] ?? 0));
            }
            if ($maxMmId > 0) {
                try {
                    $this->api->markRead($token, $convId, $maxMmId);
                } catch (Throwable $e) {
                }
                $this->markReadLocal($localUserId, $friendLocalId, $maxMmId);
            }
        }

        return $this->localMessages($localUserId, $friendLocalId, $lastId, false);
    }

    private function localMessages(int $localUserId, int $friendLocalId, int $lastId, bool $markRead): array
    {
        $query = Db::table('chat_messages')
            ->where(function ($q) use ($localUserId, $friendLocalId) {
                $q->where(function ($q2) use ($localUserId, $friendLocalId) {
                    $q2->where('from_user_id', $localUserId)->where('to_user_id', $friendLocalId);
                })->whereOr(function ($q2) use ($localUserId, $friendLocalId) {
                    $q2->where('from_user_id', $friendLocalId)->where('to_user_id', $localUserId);
                });
            });

        if ($lastId > 0) {
            $messages = $query->where('id', '>', $lastId)->order('id', 'asc')->limit(50)->select()->toArray();
        } else {
            $messages = $query->order('id', 'desc')->limit(50)->select()->toArray();
            $messages = array_reverse($messages);
        }

        if ($markRead) {
            Db::table('chat_messages')
                ->where('from_user_id', $friendLocalId)
                ->where('to_user_id', $localUserId)
                ->where('is_read', 0)
                ->update(['is_read' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        foreach ($messages as &$message) {
            if (($message['message_type'] ?? '') === 'image' && !empty($message['file_id'])) {
                $message['content'] = '/file/show/' . $message['file_id'];
            }
        }
        unset($message);

        return $messages;
    }

    public function send(int $localUserId, int $friendLocalId, string $messageType, string $content): array
    {
        $token = $this->token();
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录', 'message_row' => null];
        }
        $content = trim($content);
        if ($content === '') {
            return ['ok' => false, 'message' => '消息内容不能为空', 'message_row' => null];
        }

        $conv = $this->ensureConversation($localUserId, $friendLocalId, $token);
        if (!$conv) {
            return ['ok' => false, 'message' => '创建会话失败，请稍后重试', 'message_row' => null];
        }
        $convId = (int) ($conv['id'] ?? 0);

        $mmType = match ($messageType) {
            'image' => 'image',
            'emoji' => 'text',
            'file'  => 'file',
            default => 'text',
        };
        $mmContent = $this->contentForMm($content, $messageType);

        $result = $this->api->sendMessage($token, $convId, $mmType, $mmContent);
        if (($result['ok'] ?? false) !== true || !is_array($result['data'] ?? null)) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? '发送失败'), 'message_row' => null];
        }

        $row = $this->importMessage($result['data'], $localUserId, $friendLocalId, true);
        return ['ok' => true, 'message' => 'ok', 'message_row' => $row, 'mm' => $result['data']];
    }

    public function uploadImage(int $localUserId, int $friendLocalId, string $localPath, string $originalName): array
    {
        $token = $this->token();
        if ($token === '') {
            return ['ok' => false, 'message' => '用户中心登录已失效，请重新登录', 'message_row' => null];
        }
        $upload = $this->api->uploadFile($token, $localPath, $originalName);
        if (($upload['ok'] ?? false) !== true || !is_array($upload['data'] ?? null)) {
            return ['ok' => false, 'message' => (string) ($upload['message'] ?? '图片上传失败'), 'message_row' => null];
        }

        $url = (string) ($upload['data']['url'] ?? '');
        if ($url === '') {
            return ['ok' => false, 'message' => '图片上传返回地址为空', 'message_row' => null];
        }

        $conv = $this->ensureConversation($localUserId, $friendLocalId, $token);
        if (!$conv) {
            return ['ok' => false, 'message' => '创建会话失败，请稍后重试', 'message_row' => null];
        }

        $extra = [
            'name' => $originalName,
            'size' => (int) @filesize($localPath),
        ];
        $result = $this->api->sendMessage($token, (int) ($conv['id'] ?? 0), 'image', $url, $extra);
        if (($result['ok'] ?? false) !== true || !is_array($result['data'] ?? null)) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? '图片发送失败'), 'message_row' => null];
        }

        $row = $this->importMessage($result['data'], $localUserId, $friendLocalId, true);
        return ['ok' => true, 'message' => 'ok', 'message_row' => $row, 'mm' => $result['data']];
    }

    public function unread(int $localUserId): int
    {
        $token = $this->token();
        if ($token !== '') {
            $result = $this->api->conversations($token);
            if (($result['ok'] ?? false) === true && is_array($result['data'] ?? null)) {
                $total = 0;
                foreach ($result['data'] as $conv) {
                    $total += (int) ($conv['unread_count'] ?? 0);
                }
                return $total;
            }
        }

        return (int) Db::table('chat_messages')
            ->where('to_user_id', $localUserId)
            ->where('is_read', 0)
            ->count();
    }

    public function searchUsers(int $localUserId, string $keyword): array
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return [];
        }

        $users = Db::table('users')
            ->where('id', '<>', $localUserId)
            ->where('status', 1)
            ->where(function ($query) use ($keyword) {
                $query->where('id', 'like', "%{$keyword}%")
                      ->whereOr('username', 'like', "%{$keyword}%")
                      ->whereOr('phone', 'like', "%{$keyword}%")
                      ->whereOr('email', 'like', "%{$keyword}%")
                      ->whereOr('real_name', 'like', "%{$keyword}%");
            })
            ->limit(20)
            ->select()
            ->toArray();

        $token = $this->token();
        if ($token !== '') {
            $result = $this->api->searchUsers($token, $keyword);
            if (($result['ok'] ?? false) === true && is_array($result['data'] ?? null)) {
                $existing = [];
                foreach ($users as $user) {
                    $existing[(int) $user['id']] = true;
                }
                foreach ($result['data'] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $user = $this->auth->ensureUserByMm($item);
                    if (!$user || (int) $user->id === $localUserId || isset($existing[(int) $user->id])) {
                        continue;
                    }
                    try {
                        $this->auth->syncUser($user, $item);
                    } catch (Throwable $e) {
                    }
                    $users[] = Db::table('users')->where('id', (int) $user->id)->find();
                    $existing[(int) $user->id] = true;
                }
            }
        }

        return $users;
    }

    public function notifyFriendRequest(int $localUserId, int $friendLocalId, string $message = ''): void
    {
        $token = $this->token();
        if ($token === '') {
            return;
        }
        $toUid = $this->uidForLocal($friendLocalId);
        if ($toUid <= 0) {
            return;
        }
        try {
            $this->api->sendFriendRequest($token, $toUid, $message);
        } catch (Throwable $e) {
        }
    }

    public function notifyFriendAccepted(int $localUserId, int $fromLocalId): void
    {
        $token = $this->token();
        if ($token === '') {
            return;
        }
        $fromUid = $this->uidForLocal($fromLocalId);
        if ($fromUid <= 0) {
            return;
        }
        try {
            $result = $this->api->friendRequests($token);
            if (($result['ok'] ?? false) === true && is_array($result['data']['incoming'] ?? null)) {
                foreach ($result['data']['incoming'] as $request) {
                    if ((int) ($request['from_uid'] ?? 0) === $fromUid) {
                        $this->api->acceptFriendRequest($token, (int) $request['id']);
                        break;
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }

    public function notifyFriendRemoved(int $localUserId, int $friendLocalId): void
    {
        $token = $this->token();
        if ($token === '') {
            return;
        }
        $uid = $this->uidForLocal($friendLocalId);
        if ($uid <= 0) {
            return;
        }
        try {
            $this->api->removeFriend($token, $uid);
        } catch (Throwable $e) {
        }
    }

    private function importMessage(array $mmMessage, int $localUserId, int $friendLocalId, bool $read = false): ?array
    {
        $mmId = (int) ($mmMessage['id'] ?? 0);
        if ($mmId <= 0) {
            return null;
        }
        $existing = Db::table('chat_messages')->where('mm_message_id', $mmId)->find();
        if ($existing) {
            if ($read) {
                Db::table('chat_messages')->where('id', (int) $existing['id'])->update(['is_read' => 1]);
                $existing['is_read'] = 1;
            }
            return $existing;
        }

        $senderUid = (int) ($mmMessage['sender_uid'] ?? 0);
        $myUid = $this->uidForLocal($localUserId);
        if ($senderUid === $myUid) {
            $fromLocal = $localUserId;
        } elseif ($senderUid === $this->uidForLocal($friendLocalId)) {
            $fromLocal = $friendLocalId;
        } else {
            $fromLocal = $this->localForUid($senderUid);
        }
        if ($fromLocal <= 0) {
            $fromLocal = $localUserId;
        }
        $toLocal = $fromLocal === $localUserId ? $friendLocalId : $localUserId;

        $type = (string) ($mmMessage['type'] ?? 'text');
        $messageType = match ($type) {
            'image' => 'image',
            'text', 'system' => 'text',
            default => 'text',
        };
        $content = (string) ($mmMessage['content'] ?? '');
        $createdAt = $this->formatTime((string) ($mmMessage['created_at'] ?? ''));
        if ($createdAt === '') {
            $createdAt = date('Y-m-d H:i:s');
        }

        try {
            $id = Db::table('chat_messages')->insertGetId([
                'from_user_id'  => $fromLocal,
                'to_user_id'    => $toLocal,
                'message_type'  => $messageType,
                'content'       => $content,
                'file_id'       => null,
                'is_read'       => $read || $fromLocal === $localUserId ? 1 : 0,
                'mm_message_id' => $mmId,
                'created_at'    => $createdAt,
                'updated_at'    => $createdAt,
            ]);
        } catch (Throwable $e) {
            $row = Db::table('chat_messages')->where('mm_message_id', $mmId)->find();
            return $row ?: null;
        }

        return Db::table('chat_messages')->where('id', $id)->find();
    }

    private function markReadLocal(int $localUserId, int $friendLocalId, int $maxMmId): void
    {
        if ($maxMmId <= 0) {
            return;
        }
        Db::table('chat_messages')
            ->where('from_user_id', $friendLocalId)
            ->where('to_user_id', $localUserId)
            ->where('mm_message_id', '<=', $maxMmId)
            ->where('is_read', 0)
            ->update(['is_read' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private function contentForMm(string $content, string $messageType): string
    {
        if ($messageType !== 'image') {
            return $content;
        }
        if (preg_match('#^https?://#i', $content)) {
            return $content;
        }
        if (preg_match('#^/file/show/(\d+)#', $content, $m)) {
            $path = Db::table('file_management')->where('id', (int) $m[1])->value('file_path');
            if ($path) {
                $content = (string) $path;
            }
        }
        if (str_starts_with($content, '/')) {
            return 'https://888.zmvip.cn' . $content;
        }
        return $content;
    }

    private function previewContent(string $type, string $content): string
    {
        if ($type === 'image') {
            return '[图片]';
        }
        if ($type === 'file') {
            return '[文件]';
        }
        return $content;
    }

    private function formatTime(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $time = strtotime($value);
        return $time ? date('Y-m-d H:i:s', $time) : '';
    }
}