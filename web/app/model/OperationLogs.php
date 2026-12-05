<?php

namespace app\model;

use think\Model;

class OperationLogs extends Model
{
    protected $name = 'operation_logs';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = false;
    
    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }
}
