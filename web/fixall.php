<?php
error_reporting(0);
$f = '/www/wwwroot/888.zmvip.cn/app/controller/PersonalInvest.php';
$out = '/www/wwwroot/888.zmvip.cn/public/diag_result.json';

function w($k,$v) { global $r; $r[$k]=$v; }
w('time', date('Y-m-d H:i:s'));

$bd = '/www/backup/path/888.zmvip.cn';
$ts = glob($bd.'/*.tar.gz');
usort($ts, function($a,$b){return filemtime($b)-filemtime($a);});
if(empty($ts)){w('step1','FAIL:no_backup');echo json_encode($r);exit;}
$p = new PharData($ts[0]);
$found = false;
foreach($p as $e){
    if(strpos($e->getPathname(),'PersonalInvest.php')!==false){
        $e->extractTo('/tmp',strstr($e->getPathname(),'app/'),true);
        $found=true;break;
    }
}
if(!$found){w('step1','FAIL:not_in_backup');echo json_encode($r);exit;}

copy('/tmp/app/controller/PersonalInvest.php',$f);
$c = file_get_contents($f);
w('step1','OK:restored');
w('size',strlen($c));
w('braces',substr_count($c,'{').'/'.substr_count($c,'}'));
w('diff',substr_count($c,'{')-substr_count($c,'}'));
w('has_ps',strpos($c,'profit_sharing')!==false?1:0);
w('has_err',strpos($c,'不存在活跃')!==false?1:0);

$lint = shell_exec("php -l '$f' 2>&1");
w('lint',trim($lint));
if(strpos($lint,'No syntax errors')===false){
    w('step2','FAIL:syntax_error');
}else{
    w('step2','OK:syntax_ok');
}

shell_exec("rm -rf /www/wwwroot/888.zmvip.cn/runtime/temp/* /www/wwwroot/888.zmvip.cn/runtime/cache/*");
shell_exec("php -r 'opcache_reset();'");
w('step3','OK:cache_cleared');

$ck = curl_init();
curl_setopt($ck,CURLOPT_URL,'https://888.zmvip.cn/api/login');
curl_setopt($ck,CURLOPT_POST,1);
curl_setopt($ck,CURLOPT_POSTFIELDS,http_build_query(['username'=>'1001','password'=>'YOUR_PASSWORD','second_password'=>'YOUR_PASSWORD']));
curl_setopt($ck,CURLOPT_RETURNTRANSFER,1);
curl_setopt($ck,CURLOPT_SSL_VERIFYPEER,0);
curl_setopt($ck,CURLOPT_COOKIEJAR,'/tmp/dc.txt');
curl_setopt($ck,CURLOPT_HTTPHEADER,['X-Requested-With:XMLHttpRequest']);
$lr = curl_exec($ck);
w('login_http',curl_getinfo($ck,CURLINFO_HTTP_CODE));
w('login_body',substr($lr,0,200));
curl_close($ck);

sleep(1);

$cp = curl_init();
curl_setopt($cp,CURLOPT_URL,'https://888.zmvip.cn/personal-invest');
curl_setopt($cp,CURLOPT_RETURNTRANSFER,1);
curl_setopt($cp,CURLOPT_SSL_VERIFPEER,0);
curl_setopt($cp,CURLOPT_COOKIEFILE,'/tmp/dc.txt');
$pr = curl_exec($cp);
$ph = curl_getinfo($cp,CURLINFO_HTTP_CODE);
curl_close($cp);
w('page_http',$ph);

if(strpos($pr,'语法错误')!==false) w('result','STILL_BROKEN');
elseif(strpos($pr,'资产记录')!==false||strpos($pr,'申请添加记录')!==false) w('result','PAGE_OK');
elseif($ph==500) w('result','HTTP_500');
else w('result','UNKNOWN');

file_put_contents($out,json_encode($r,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
echo json_encode($r);
