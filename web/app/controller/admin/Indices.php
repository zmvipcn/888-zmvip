<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;
use think\facade\Cache;

class Indices extends BaseController
{
    protected $middleware = [AdminAuth::class];

    public function index()
    {
        $userId = Session::get('user_id');
        $currentUser = getCurrentUser();
        
        if (!$currentUser || $currentUser['role'] != 'admin') {
            return redirect('/index');
        }
        
        $success = '';
        $error = '';
        
        if ($this->request->isPost()) {
            $action = $this->request->post('action', '');

            if ($action === 'fetch_today') {
                $result = $this->fetchTodayIndices();
                if ($result['success']) {
                    $success = $result['message'];
                } else {
                    $error = $result['message'];
                }
            }
        }
        
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 30;
        
        // 先获取所有数据，然后在PHP中过滤休盘日
        $allIndices = Db::table('stock_indices')
            ->order('index_date', 'asc')
            ->select()
            ->toArray();
        
        // 过滤休盘日
        $filteredIndices = [];
        $prevData = null;
        
        foreach ($allIndices as $idx) {
            $isHoliday = false;
            
            // 条件1：三个指数涨跌幅都接近0
            $allChangesNearZero = (
                abs($idx['shanghai_change']) <= 0.0001 &&
                abs($idx['shenzhen_change']) <= 0.0001 &&
                abs($idx['chinext_change']) <= 0.0001
            );
            
            // 条件2：和前一个记录的指数数值都一样
            $sameAsPrev = false;
            if ($prevData !== null) {
                $shanghaiSame = ($idx['shanghai_index'] == $prevData['shanghai_index']);
                $shenzhenSame = ($idx['shenzhen_index'] == $prevData['shenzhen_index']);
                $chinextSame = ($idx['chinext_index'] == $prevData['chinext_index']);
                $sameAsPrev = ($shanghaiSame && $shenzhenSame && $chinextSame);
            }
            
            $isHoliday = $allChangesNearZero || $sameAsPrev;
            
            if (!$isHoliday) {
                $filteredIndices[] = $idx;
                $prevData = $idx;
            }
        }
        
        // 逆序显示
        $filteredIndices = array_reverse($filteredIndices);
        
        $totalCount = count($filteredIndices);
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        // 获取当前页的数据
        $indices = array_slice($filteredIndices, $offset, $pageSize);
        
        $pagination = [
            'total_count' => $totalCount,
            'total' => $totalCount,
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        View::assign([
            'pageTitle' => '指数管理',
            'currentUser' => $currentUser,
            'indices' => $indices,
            'pagination' => $pagination,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);
        
        return View::fetch('indices/index');
    }
    
    private function syncToShanghaiIndex($date, $changeRate)
    {
        $existing = Db::table('shanghai_index')
            ->where('index_date', $date)
            ->find();
        
        if ($existing) {
            Db::table('shanghai_index')
                ->where('index_date', $date)
                ->update([
                    'daily_change_rate' => $changeRate,
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
        } else {
            Db::table('shanghai_index')->insert([
                'index_date' => $date,
                'daily_change_rate' => $changeRate,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]);
        }
    }
    
    public function fetchToday()
    {
        $userId = Session::get('user_id');
        $currentUser = getCurrentUser();

        if (!$currentUser || $currentUser['role'] != 'admin') {
            return json(['success' => false, 'message' => '无权限']);
        }

        $result = $this->fetchTodayIndices();
        return json($result);
    }
    
    private function fetchTodayIndices()
    {
        $today = date('Y-m-d');
        
        try {
            $shanghaiData = $this->fetchIndexFromSina('sh000001');
            $shenzhenData = $this->fetchIndexFromSina('sz399001');
            $chinextData = $this->fetchIndexFromSina('sz399006');
            
            if (!$shanghaiData || !$shenzhenData || !$chinextData) {
                return ['success' => false, 'message' => '获取指数数据失败，请稍后重试'];
            }
            
            // 检查是否为休盘日（三个指数的涨跌幅都接近0）
            $isHoliday = (
                abs($shanghaiData['change_rate']) <= 0.0001 &&
                abs($shenzhenData['change_rate']) <= 0.0001 &&
                abs($chinextData['change_rate']) <= 0.0001
            );
            
            if ($isHoliday) {
                return ['success' => true, 'message' => '今天是休盘日，不保存数据'];
            }
            
            $existing = Db::table('stock_indices')
                ->where('index_date', $today)
                ->find();
            
            $data = [
                'shanghai_index' => $shanghaiData['current'],
                'shanghai_change' => $shanghaiData['change_rate'],
                'shenzhen_index' => $shenzhenData['current'],
                'shenzhen_change' => $shenzhenData['change_rate'],
                'chinext_index' => $chinextData['current'],
                'chinext_change' => $chinextData['change_rate'],
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            if ($existing) {
                Db::table('stock_indices')
                    ->where('index_date', $today)
                    ->update($data);
            } else {
                $data['index_date'] = $today;
                $data['created_at'] = date('Y-m-d H:i:s');
                Db::table('stock_indices')->insert($data);
            }
            
            $this->syncToShanghaiIndex($today, $shanghaiData['change_rate']);
            
            return ['success' => true, 'message' => '指数数据获取成功！', 'data' => $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '获取指数数据失败：' . $e->getMessage()];
        }
    }
    
    private function fetchIndexFromSina($code)
    {
        // 转换为腾讯API格式
        $tencentCode = $code;
        if (strpos($code, 'sh') === 0) {
            $tencentCode = 'sh' . substr($code, 2);
        } elseif (strpos($code, 'sz') === 0) {
            $tencentCode = 'sz' . substr($code, 2);
        }

        $url = "http://qt.gtimg.cn/q={$tencentCode}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ]);

        $response = curl_exec($ch);

        if ($response === false || empty($response)) {
            return null;
        }

        // 解析腾讯API返回数据
        // 格式: v_sh000001="1~上证指数~000001~4095.45~4129.10~4117.57..."
        if (preg_match('/="([^"]+)"/', $response, $matches)) {
            $data = explode('~', $matches[1]);

            // 腾讯API字段位置：3=当前价格, 4=昨日收盘, 5=今日开盘, 32=涨跌幅百分比
            if (count($data) >= 33) {
                $current = floatval($data[3]);
                $previousClose = floatval($data[4]);
                // 腾讯直接提供涨跌幅百分比
                $changeRate = floatval($data[32]);

                return [
                    'current' => $current,
                    'previous_close' => $previousClose,
                    'change_rate' => $changeRate
                ];
            }
        }

        return null;
    }
    
    public function autoFetch()
    {
        $token = $this->request->get('token', '');
        $configToken = Cache::get('auto_fetch_token', 'your-secret-token-here');

        if ($token !== $configToken) {
            return json(['code' => 403, 'message' => '无效的Token']);
        }

        $now = time();
        $weekday = intval(date('N', $now));

        // 周末不获取数据
        if ($weekday > 5) {
            return json(['code' => 200, 'message' => '周末不执行自动获取']);
        }

        $result = $this->fetchTodayIndices();
        return json($result);
    }
}
