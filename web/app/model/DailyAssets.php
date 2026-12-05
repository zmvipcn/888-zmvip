<?php

namespace app\model;

use think\Model;

class DailyAssets extends Model
{
    protected $name = 'daily_assets';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    
    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }
}
