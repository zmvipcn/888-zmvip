<?php

namespace app\model;

use think\Model;

class Transactions extends Model
{
    protected $name = 'transactions';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = false;
    
    public function stock()
    {
        return $this->belongsTo(Stocks::class, 'stock_code', 'stock_code');
    }
    
    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }
}
