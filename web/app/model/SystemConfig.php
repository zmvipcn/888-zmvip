<?php

namespace app\model;

use think\Model;

class SystemConfig extends Model
{
    protected $name = 'system_config';
    protected $pk = 'id';
    protected $autoWriteTimestamp = true;
    protected $createTime = false;
    protected $updateTime = 'updated_at';
}
