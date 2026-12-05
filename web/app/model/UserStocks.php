<?php

namespace app\model;

use think\Model;

class UserStocks extends Model
{
    protected $name = 'user_stocks';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    
    public function stock()
    {
        return $this->belongsTo(Stocks::class, 'stock_code', 'stock_code');
    }
    
    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }
}
