<?php

namespace app\service;

use think\facade\Db;

class UserIdService
{
    const MIN_USER_ID = 1000;
    const ADMIN_ID = 1000;

    public function getNextAvailableId()
    {
        $existingIds = Db::table('users')
            ->where('id', '>=', self::MIN_USER_ID)
            ->column('id');
        
        $existingIds = array_map('intval', $existingIds);
        sort($existingIds);
        
        if (empty($existingIds)) {
            return self::MIN_USER_ID;
        }
        
        for ($i = self::MIN_USER_ID; $i <= max($existingIds) + 1; $i++) {
            if (!in_array($i, $existingIds)) {
                return $i;
            }
        }
        
        return max($existingIds) + 1;
    }

    public function isIdAvailable($id)
    {
        if ($id < self::MIN_USER_ID) {
            return false;
        }
        
        $exists = Db::table('users')->where('id', $id)->find();
        return !$exists;
    }

    public function ensureAdminExists()
    {
        $admin = Db::table('users')->where('id', self::ADMIN_ID)->find();
        
        if (!$admin) {
            Db::table('users')->insert([
                'id' => self::ADMIN_ID,
                'username' => 'admin',
                'password' => hashPassword('Admin123'),
                'real_name' => '系统管理员',
                'phone' => '',
                'email' => '',
                'role' => 'admin',
                'status' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            return true;
        }
        
        return false;
    }
}
