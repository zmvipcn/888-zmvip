<?php

namespace app\model;

use think\Model;

class ProfitSharing extends Model
{
    protected $name = 'profit_sharing';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = false;
    
    public function investor()
    {
        return $this->belongsTo(Users::class, 'investor_id');
    }
    
    public function manager()
    {
        return $this->belongsTo(Users::class, 'manager_id');
    }
}
