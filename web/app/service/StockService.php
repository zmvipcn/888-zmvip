<?php

namespace app\service;

class StockService
{
    private static $instance = null;
    private $lastRefreshTime = [];
    
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getFromTencent($stockCode)
    {
        $code = strtolower($stockCode);
        
        try {
            $url = "http://qt.gtimg.cn/q={$code}";
            $response = @file_get_contents($url);
            
            if ($response === false) {
                return false;
            }
            
            $pattern = '/v_' . preg_quote($code, '/') . '="([^"]+)"/';
            preg_match($pattern, $response, $matches);
            
            if (empty($matches[1])) {
                return false;
            }
            
            $data = explode('~', $matches[1]);
            
            if (count($data) < 50) {
                return false;
            }
            
            $stockName = mb_convert_encoding($data[1] ?? '', 'UTF-8', 'GBK');
            
            return [
                'stock_code' => strtoupper($code),
                'stock_name' => $stockName,
                'current_price' => floatval($data[3] ?? 0),
                'prev_close' => floatval($data[4] ?? 0),
                'open_price' => floatval($data[5] ?? 0),
                'high_price' => floatval($data[33] ?? 0),
                'low_price' => floatval($data[34] ?? 0),
                'change_percent' => floatval($data[32] ?? 0),
                'change_amount' => floatval($data[31] ?? 0),
                'volume' => intval($data[6] ?? 0),
                'amount' => floatval($data[37] ?? 0),
                'timestamp' => time()
            ];
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function getFromSina($stockCode)
    {
        $code = strtolower($stockCode);
        
        try {
            $url = "http://hq.sinajs.cn/list={$code}";
            $response = @file_get_contents($url);
            
            if ($response === false) {
                return false;
            }
            
            $pattern = '/hq_str_' . preg_quote($code, '/') . '"([^"]+)"/';
            preg_match($pattern, $response, $matches);
            
            if (empty($matches[1])) {
                return false;
            }
            
            $data = explode(',', $matches[1]);
            
            if (count($data) < 32) {
                return false;
            }
            
            $stockName = mb_convert_encoding($data[0] ?? '', 'UTF-8', 'GBK');
            
            $currentPrice = floatval($data[3] ?? 0);
            $prevClose = floatval($data[2] ?? 0);
            $change = $currentPrice - $prevClose;
            $changePercent = $prevClose > 0 ? ($change / $prevClose * 100) : 0;
            
            return [
                'stock_code' => strtoupper($code),
                'stock_name' => $stockName,
                'current_price' => $currentPrice,
                'prev_close' => $prevClose,
                'open_price' => floatval($data[1] ?? 0),
                'high_price' => floatval($data[4] ?? 0),
                'low_price' => floatval($data[5] ?? 0),
                'change_percent' => round($changePercent, 4),
                'change_amount' => round($change, 4),
                'volume' => intval($data[8] ?? 0),
                'amount' => floatval($data[9] ?? 0),
                'timestamp' => time()
            ];
            
        } catch (\Exception $e) {
            return false;
        }
    }
    
    public function getStockData($stockCode, $forceRefresh = false)
    {
        $code = normalizeStockCode($stockCode);
        $cacheKey = $code;
        
        if (!$forceRefresh && isset($this->lastRefreshTime[$cacheKey])) {
            $timeDiff = time() - $this->lastRefreshTime[$cacheKey];
            if ($timeDiff < STOCK_REFRESH_INTERVAL) {
                $cached = \app\model\Stocks::where('stock_code', strtoupper($code))->find();
                if ($cached && !empty($cached->current_price)) {
                    return $cached->toArray();
                }
            }
        }
        
        $data = $this->getFromTencent($code);
        
        if ($data === false) {
            $data = $this->getFromSina($code);
        }
        
        if ($data !== false) {
            $this->lastRefreshTime[$cacheKey] = time();
            $this->saveToDatabase($data);
        }
        
        return $data;
    }
    
    public function getMultipleStocks($stockCodes)
    {
        $results = [];
        
        foreach ($stockCodes as $code) {
            $data = $this->getStockData($code);
            if ($data !== false) {
                $results[] = $data;
            }
        }
        
        return $results;
    }
    
    private function saveToDatabase($data)
    {
        $stock = \app\model\Stocks::where('stock_code', $data['stock_code'])->find();
        
        if ($stock) {
            $stock->save([
                'stock_name' => $data['stock_name'],
                'current_price' => $data['current_price'],
                'prev_close' => $data['prev_close'],
                'open_price' => $data['open_price'],
                'high_price' => $data['high_price'],
                'low_price' => $data['low_price'],
                'change_percent' => $data['change_percent'],
                'change_amount' => $data['change_amount'],
                'volume' => $data['volume'],
                'amount' => $data['amount'],
                'last_update' => date('Y-m-d H:i:s')
            ]);
        } else {
            \app\model\Stocks::create([
                'stock_code' => $data['stock_code'],
                'stock_name' => $data['stock_name'],
                'current_price' => $data['current_price'],
                'prev_close' => $data['prev_close'],
                'open_price' => $data['open_price'],
                'high_price' => $data['high_price'],
                'low_price' => $data['low_price'],
                'change_percent' => $data['change_percent'],
                'change_amount' => $data['change_amount'],
                'volume' => $data['volume'],
                'amount' => $data['amount'],
                'last_update' => date('Y-m-d H:i:s')
            ]);
        }
    }
    
    public function get10DayHighClose($stockCode)
    {
        $result = \think\facade\Db::table('stock_price_history')
            ->where('stock_code', $stockCode)
            ->where('price_date', '>=', date('Y-m-d', strtotime('-10 days')))
            ->max('close_price');
        
        return $result ?? 0;
    }
    
    public function isTradingDay()
    {
        return isTradingDay();
    }
}
