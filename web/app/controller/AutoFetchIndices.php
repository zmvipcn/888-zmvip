<?php

namespace app\controller;

use app\BaseController;
use think\facade\Db;
use think\facade\Cache;

class AutoFetchIndices extends BaseController
{
    /**
     * 自动获取当日指数数据 - 供定时任务调用
     */
    public function index()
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

            // 同步到 shanghai_index 表
            $shExisting = Db::table('shanghai_index')->where('index_date', $today)->find();
            if ($shExisting) {
                Db::table('shanghai_index')->where('index_date', $today)->update([
                    'daily_change_rate' => $shanghaiData['change_rate'],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } else {
                Db::table('shanghai_index')->insert([
                    'index_date' => $today,
                    'daily_change_rate' => $shanghaiData['change_rate'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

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
}
