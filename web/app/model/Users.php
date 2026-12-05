<?php

namespace app\model;

use think\Model;

class Users extends Model
{
    protected $name = 'users';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';
    
    public function getAvatarAttr($value)
    {
        return $value ?: '';
    }
    
    public function getRealNameAttr($value)
    {
        return $value ?: '';
    }
    
    public function getPhoneAttr($value)
    {
        return $value ?: '';
    }
    
    public function getEmailAttr($value)
    {
        return $value ?: '';
    }
    
    public function getSignatureAttr($value)
    {
        return $value ?: '';
    }
    
    public function stocks()
    {
        return $this->hasMany(UserStocks::class, 'user_id');
    }
    
    public function transactions()
    {
        return $this->hasMany(Transactions::class, 'user_id');
    }
    
    public function dailyAssets()
    {
        return $this->hasMany(DailyAssets::class, 'user_id');
    }
    
    public function netValues()
    {
        return $this->hasMany(NetValues::class, 'user_id');
    }
    
    public function friends()
    {
        return $this->belongsToMany(Users::class, UserFriends::class, 'friend_id', 'user_id');
    }
}
