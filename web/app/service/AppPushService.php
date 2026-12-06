<?php

namespace app\service;

use think\facade\Db;
use app\WebSocketHelper;

/**
 * APP版本推送服务
 * 按用户推送分组创建站内通知并通过WebSocket实时推送
 */
class AppPushService
{
    public const GROUPS = [
        'test'   => '测试用户',
        'early'  => '尝鲜用户',
        'formal' => '正式用户',
    ];

    /**
     * 向指定分组推送某个APP版本
     *
     * @param int   $versionId app_versions.id
     * @param array $groups    test/early/formal
     * @return array
     */
    public static function pushVersion($versionId, array $groups)
    {
        $versionId = intval($versionId);
        $version = Db::table('app_versions')->where('id', $versionId)->find();
        if (!$version) {
            return ['success' => false, 'message' => 'APP版本不存在', 'groups' => []];
        }

        $groups = array_values(array_intersect(array_keys(self::GROUPS), $groups));
        if (empty($groups)) {
            return ['success' => false, 'message' => '未选择推送分组', 'groups' => []];
        }

        $now  = date('Y-m-d H:i:s');
        $link = '/api/help/downloadApp?id=' . $versionId;
        $title = '发现新版本 v' . $version['version'];
        $content = !empty($version['update_log']) ? $version['update_log'] : '点击查看并下载最新版本';

        $result = [];
        foreach ($groups as $group) {
            $flag   = 'push_' . $group;
            $flagAt = $flag . '_at';

            // 原子占用，避免重复推送
            $affected = Db::table('app_versions')
                ->where('id', $versionId)
                ->where($flag, 0)
                ->update([
                    $flag   => 1,
                    $flagAt => $now,
                    'updated_at' => $now,
                ]);

            if (!$affected) {
                $result[$group] = ['pushed' => false, 'reason' => 'already', 'count' => 0];
                continue;
            }

            $userIds = Db::table('users')
                ->where('push_group', $group)
                ->where('status', 1)
                ->column('id');

            $count = 0;
            foreach ($userIds as $uid) {
                try {
                    $notificationId = Db::table('notifications')->insertGetId([
                        'user_id'    => $uid,
                        'type'       => 'app_update',
                        'title'      => $title,
                        'content'    => $content,
                        'link'       => $link,
                        'is_read'    => 0,
                        'created_at' => $now,
                    ]);

                    WebSocketHelper::pushNotification($uid, [
                        'id'         => $notificationId,
                        'type'       => 'app_update',
                        'title'      => $title,
                        'content'    => $content,
                        'link'       => $link,
                        'created_at' => $now,
                    ]);
                    $count++;
                } catch (\Throwable $e) {
                    // 单个用户失败不影响整体推送
                }
            }

            $result[$group] = ['pushed' => true, 'count' => $count];
        }

        return ['success' => true, 'message' => '推送完成', 'groups' => $result];
    }
}