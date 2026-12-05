<?php

namespace app\model;

use think\Model;

class UserFriends extends Model
{
    protected $name = 'user_friends';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    
    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }
    
    public function friend()
    {
        return $this->belongsTo(Users::class, 'friend_id');
    }
}
