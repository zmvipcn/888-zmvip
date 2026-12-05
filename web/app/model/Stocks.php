<?php

namespace app\model;

use think\Model;

class Stocks extends Model
{
    protected $name = 'stocks';
    protected $pk = 'id';
    protected $autoWriteTimestamp = false;
    
    public function getStockCodeAttr($value)
    {
        return strtoupper($value);
    }
    
    public function getCurrentPriceAttr($value)
    {
        return floatval($value);
    }
    
    public function getChangePercentAttr($value)
    {
        return floatval($value);
    }
}
