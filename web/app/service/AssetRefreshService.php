<?php

namespace app\service;

use think\facade\Db;
use think\Exception;

class AssetRefreshService
{
    private static function log($message)
    {
        $logFile = __DIR__ . '/../../runtime/log/refresh_debug.log';
        $time = date('Y-m-d H:i:s');
        file_put_contents($logFile, "[{$time}] {$message}" . PHP_EOL, FILE_APPEND);
    }

    public static function refreshAllData($userId)
    {
        self::log("开始刷新数据，用户ID: {$userId}");

        Db::startTrans();
        try {
            self::log("步骤1: 重新生成净值数据");
            $netValueResult = NetValueService::generateForUser($userId);
            if ($netValueResult === false) {
                self::log("净值生成返回false，可能没有数据");
            }

            self::log("步骤2: 重新计算资产数据");
            self::recalculateAssets($userId);

            self::log("步骤3: 重新计算划转数据");
            self::recalculateTransfers($userId);

            self::log("步骤4: 重新计算投资人份额");
            self::recalculateInvestorShares($userId);

            Db::commit();
            self::log("数据刷新成功");
            return ['success' => true, 'message' => '数据刷新成功'];
        } catch (\Exception $e) {
            Db::rollback();
            self::log("错误: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage() . ' (File: ' . $e->getFile() . ', Line: ' . $e->getLine() . ')'];
        }
    }

    private static function recalculateAssets($userId)
    {
        $assets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();

        if (empty($assets)) {
            return;
        }

        $transferRecords = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->field('transfer_date,
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
            ->group('transfer_date')
            ->select()
            ->toArray();

        $transferMap = [];
        foreach ($transferRecords as $record) {
            $transferMap[$record['transfer_date']] = floatval($record['net_amount']);
        }

        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        $netValueMap = [];
        $netValueChangeMap = [];
        $prevNetValue = null;
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
            $currentNetValue = floatval($nv['net_value']);
            if ($prevNetValue !== null && $prevNetValue > 0) {
                $changeRate = ($currentNetValue - $prevNetValue) / $prevNetValue * 100;
                $netValueChangeMap[$nv['value_date']] = $changeRate;
            }
            $prevNetValue = $currentNetValue;
        }

        $prevAsset = null;
        $dailyProfits = [];

        foreach ($assets as &$asset) {
            $date = $asset['asset_date'];
            $currentTotal = floatval($asset['total_asset']);
            $transferNet = $transferMap[$date] ?? 0;

            if ($prevAsset !== null) {
                $prevTotal = floatval($prevAsset['total_asset']);
                $dailyProfit = $currentTotal - $prevTotal - $transferNet;
                
                if (isset($netValueChangeMap[$date])) {
                    $dailyRate = $netValueChangeMap[$date];
                } else {
                    $dailyRate = $prevTotal > 0 ? ($dailyProfit / $prevTotal * 100) : 0;
                }
            } else {
                $dailyProfit = 0;
                $dailyRate = 0;
            }

            $dailyProfits[$date] = $dailyProfit;

            $weeklyProfit = self::calculatePeriodProfit($dailyProfits, $date, 7);

            $monthlyProfit = self::calculateMonthlyProfit($dailyProfits, $date);

            $assetNetValue = isset($netValueMap[$date]) ? $netValueMap[$date] : 0;

            Db::table('daily_assets')
                ->where('id', $asset['id'])
                ->update([
                    'net_value' => round($assetNetValue, 5),
                    'daily_profit' => round($dailyProfit, 2),
                    'daily_rate' => round($dailyRate, 4),
                    'weekly_profit' => round($weeklyProfit, 2),
                    'monthly_profit' => round($monthlyProfit, 2),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);

            $prevAsset = $asset;
        }
        unset($asset);
    }

    private static function calculatePeriodProfit($dailyProfits, $currentDate, $days)
    {
        $total = 0;
        $currentTimestamp = strtotime($currentDate);

        foreach ($dailyProfits as $date => $profit) {
            $timestamp = strtotime($date);
            $diffDays = ($currentTimestamp - $timestamp) / 86400;

            if ($diffDays >= 0 && $diffDays < $days) {
                $total += $profit;
            }
        }

        return $total;
    }

    private static function calculateMonthlyProfit($dailyProfits, $currentDate)
    {
        $total = 0;
        $currentYearMonth = substr($currentDate, 0, 7);

        foreach ($dailyProfits as $date => $profit) {
            $yearMonth = substr($date, 0, 7);
            if ($yearMonth === $currentYearMonth) {
                $total += $profit;
            }
        }

        return $total;
    }

    private static function recalculateTransfers($userId)
    {
        $transfers = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->order('transfer_date', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        if (empty($transfers)) {
            return;
        }

        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        $netValueByDate = [];
        foreach ($netValues as $nv) {
            $netValueByDate[$nv['value_date']] = floatval($nv['net_value']);
        }

        $cumulativeShares = 0;

        foreach ($transfers as &$transfer) {
            $transferDate = $transfer['transfer_date'];
            $amount = floatval($transfer['amount']);

            $pricePerShare = 1.0;
            foreach ($netValueByDate as $date => $nv) {
                if ($date <= $transferDate) {
                    $pricePerShare = $nv;
                } else {
                    break;
                }
            }

            if ($pricePerShare <= 0) {
                $pricePerShare = 1.0;
            }

            $shares = $amount / $pricePerShare;

            if ($transfer['transfer_type'] === 'in') {
                $cumulativeShares += $shares;
            } else {
                $cumulativeShares -= $shares;
            }

            Db::table('transfers')
                ->where('id', $transfer['id'])
                ->update([
                    'price_per_share' => round($pricePerShare, 6),
                    'shares' => round($shares, 2),
                    'remaining_shares' => round($cumulativeShares, 2),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
        }
        unset($transfer);
    }

    private static function recalculateInvestorShares($userId)
    {
        $investors = Db::table('profit_sharing')
            ->where('manager_id', $userId)
            ->select()
            ->toArray();

        if (empty($investors)) {
            return;
        }

        foreach ($investors as $investor) {
            $investorId = $investor['investor_id'];
            $startDate = $investor['start_date'];

            $sharesIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $totalShares = floatval($sharesIn) - floatval($sharesOut);

            Db::table('profit_sharing')
                ->where('id', $investor['id'])
                ->update([
                    'total_shares' => round($totalShares, 22)
                ]);
        }
    }

    public static function getLatestData($userId)
    {
        $latestAsset = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'desc')
            ->find();

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();

        $transferStats = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->field('
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE 0 END) as total_in,
                SUM(CASE WHEN transfer_type = "out" THEN amount ELSE 0 END) as total_out
            ')
            ->find();

        return [
            'total_asset' => $latestAsset ? floatval($latestAsset['total_asset']) : 0,
            'asset_date' => $latestAsset ? $latestAsset['asset_date'] : '-',
            'daily_profit' => $latestAsset ? floatval($latestAsset['daily_profit']) : 0,
            'daily_rate' => $latestAsset ? floatval($latestAsset['daily_rate']) : 0,
            'weekly_profit' => $latestAsset ? floatval($latestAsset['weekly_profit']) : 0,
            'monthly_profit' => $latestAsset ? floatval($latestAsset['monthly_profit']) : 0,
            'net_value' => $latestNetValue ? floatval($latestNetValue['net_value']) : 0,
            'total_shares' => $latestNetValue ? floatval($latestNetValue['total_shares']) : 0,
            'total_in' => $transferStats ? floatval($transferStats['total_in'] ?? 0) : 0,
            'total_out' => $transferStats ? floatval($transferStats['total_out'] ?? 0) : 0,
        ];
    }
}
