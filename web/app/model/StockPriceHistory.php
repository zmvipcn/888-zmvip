<?php

namespace app\model;

use think\Model;

class StockPriceHistory extends Model
{
    protected $name = 'stock_price_history';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = false;
}
