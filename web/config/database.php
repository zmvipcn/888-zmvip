<?php

return [
    'default'         => 'mysql',

    'time_query_rule' => [],

    'auto_timestamp'  => true,

    'datetime_format' => 'Y-m-d H:i:s',

    'datetime_field'  => '',

    'connections'     => [
        'mysql' => [
            'type'            => 'mysql',
            'hostname'        => '127.0.0.1',
            'database'        => '888_zmvip_cn',
            'username'        => '888_zmvip_cn',
            'password'        => 'YOUR_DB_PASSWORD',
            'hostport'        => '3306',
            'params'          => [],
            'charset'         => 'utf8mb4',
            'prefix'          => '',

            'deploy'          => 0,
            'rw_separate'     => false,
            'master_num'      => 1,
            'slave_no'        => '',
            'fields_strict'   => true,
            'break_reconnect' => false,
            'trigger_sql'     => true,
            'fields_cache'    => false,
        ],
    ],
];
