<?php

namespace app\model;

use think\Model;

class Transfers extends Model
{
    protected $name = 'transfers';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = false;
    
    public function fromUser()
    {
        return $this->belongsTo(Users::class, 'from_user_id');
    }
    
    public function toUser()
    {
        return $this->belongsTo(Users::class, 'to_user_id');
    }
}
