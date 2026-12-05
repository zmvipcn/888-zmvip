<?php

namespace app\service;

use think\facade\Db;

class NetValueService
{
    public static function generateForUser($userId, $forceUpdate = false)
    {
        $transferRecords = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->field('transfer_date, 
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE 0 END) as total_in,
                SUM(CASE WHEN transfer_type = "out" THEN amount ELSE 0 END) as total_out,
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
            ->group('transfer_date')
            ->order('transfer_date', 'asc')
            ->select()
            ->toArray();
        
        // 在forceUpdate模式下，即使没有转账记录也要继续处理
        if (empty($transferRecords) && !$forceUpdate) {
            return false;
        }
        
        $transferMap = [];
        foreach ($transferRecords as $record) {
            $transferMap[$record['transfer_date']] = floatval($record['net_amount']);
        }
        
        $firstTransferDate = !empty($transferRecords) ? $transferRecords[0]['transfer_date'] : null;
        $firstNetAmount = !empty($transferRecords) ? floatval($transferRecords[0]['net_amount']) : 0;
        
        $assetRecords = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $assetMap = [];
        foreach ($assetRecords as $record) {
            $assetMap[$record['asset_date']] = floatval($record['total_asset']);
        }
        
        if (!$forceUpdate && $firstTransferDate) {
            $firstAsset = isset($assetMap[$firstTransferDate]) ? $assetMap[$firstTransferDate] : 0;
            
            $existing = Db::table('net_values')
                ->where('user_id', $userId)
                ->where('value_date', $firstTransferDate)
                ->find();
            
            if (!$existing) {
                Db::table('net_values')->insert([
                    'user_id' => $userId,
                    'value_date' => $firstTransferDate,
                    'net_value' => 1.0000,
                    'total_shares' => $firstNetAmount,
                    'total_asset' => $firstAsset,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            } else {
                Db::table('net_values')
                    ->where('id', $existing['id'])
                    ->update([
                        'net_value' => 1.0000,
                        'total_shares' => $firstNetAmount,
                        'total_asset' => $firstAsset
                    ]);
            }
        }
        
        if ($forceUpdate) {
            // 强制更新模式：从第一个资产记录日期开始，到最新的资产日期结束
            $firstAssetRecord = Db::table('daily_assets')
                ->where('user_id', $userId)
                ->order('asset_date', 'asc')
                ->find();
            
            if (!$firstAssetRecord) {
                return false;
            }
            
            $startDate = $firstAssetRecord['asset_date'];
            
            // 获取最新的资产日期
            $latestAsset = Db::table('daily_assets')
                ->where('user_id', $userId)
                ->order('asset_date', 'desc')
                ->find();
            $endDate = $latestAsset ? $latestAsset['asset_date'] : date('Y-m-d');
        } else {
            // 正常模式
            $firstDayOfWeek = date('N', strtotime($firstTransferDate));
            if ($firstDayOfWeek >= 6) {
                $startDate = date('Y-m-d', strtotime('next monday', strtotime($firstTransferDate)));
            } else {
                $startDate = date('Y-m-d', strtotime($firstTransferDate . ' +1 day'));
            }
            
            $currentDate = date('Y-m-d');
            $currentTime = date('H:i:s');
            $cutoffTime = '15:00:00';
            
            $currentDayOfWeek = date('N', strtotime($currentDate));
            if ($currentDayOfWeek >= 6) {
                $endDate = date('Y-m-d', strtotime('last friday', strtotime($currentDate)));
            } else {
                $endDate = $currentDate;
            }
            
            if ($currentDate === $endDate && $currentTime < $cutoffTime) {
                $endDate = date('Y-m-d', strtotime($endDate . ' -1 day'));
                $endDayOfWeek = date('N', strtotime($endDate));
                if ($endDayOfWeek >= 6) {
                    $endDate = date('Y-m-d', strtotime('last friday', strtotime($endDate)));
                }
            }
        }
        
        if ($startDate > $endDate) {
            return true;
        }
        
        $prevNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<=', $startDate)
            ->order('value_date', 'desc')
            ->find();
        
        if (!$prevNetValue) {
            // 如果没有找到起始的净值记录，在forceUpdate模式下尝试创建
            if ($forceUpdate && isset($firstAssetRecord)) {
                // 在forceUpdate模式下，使用第一个资产记录创建初始净值
                $firstAssetValue = isset($assetMap[$startDate]) ? $assetMap[$startDate] : 0;
                
                // 创建初始净值记录
                Db::table('net_values')->insert([
                    'user_id' => $userId,
                    'value_date' => $startDate,
                    'net_value' => 1.0000,
                    'total_shares' => $firstNetAmount,
                    'total_asset' => $firstAssetValue,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
                
                $prevAsset = $firstAssetValue;
                $prevShares = $firstNetAmount;
                $prevNetValueVal = 1.0000;
            } else {
                return false;
            }
        } else {
            $prevAsset = floatval($prevNetValue['total_asset']);
            $prevShares = floatval($prevNetValue['total_shares']);
            $prevNetValueVal = floatval($prevNetValue['net_value']);
        }
        
        // 在forceUpdate模式下，从startDate开始处理，确保所有资产日期都被处理
        $currentDatePtr = $startDate;
        
        // 获取已存在的净值记录，避免重复计算导致历史数据变化
        $existingNetValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        $existingNetValueMap = [];
        foreach ($existingNetValues as $env) {
            $existingNetValueMap[$env['value_date']] = $env;
        }
        
        // 找到最后一个已存在的净值记录，从那里继续计算
        $lastExistingDate = null;
        if (!empty($existingNetValues)) {
            $lastExisting = end($existingNetValues);
            $lastExistingDate = $lastExisting['value_date'];
            
            // 如果最后一个已存在的记录在我们的起始日期之后，说明已有数据，直接跳过
            if ($lastExistingDate >= $startDate && !$forceUpdate) {
                // 只从最后一个已存在日期的下一天开始计算
                $prevNetValue = $lastExisting;
                $prevAsset = floatval($prevNetValue['total_asset']);
                $prevShares = floatval($prevNetValue['total_shares']);
                $prevNetValueVal = floatval($prevNetValue['net_value']);
                $currentDatePtr = date('Y-m-d', strtotime($lastExistingDate . ' +1 day'));
            }
        }
        
        while ($currentDatePtr <= $endDate) {
            $dayOfWeek = date('N', strtotime($currentDatePtr));
            
            // 强制更新模式下处理所有日期，包括周末
            if (!$forceUpdate && $dayOfWeek >= 6) {
                $currentDatePtr = date('Y-m-d', strtotime($currentDatePtr . ' +1 day'));
                continue;
            }
            
            // 检查该日期是否已存在净值记录
            $existingRecord = isset($existingNetValueMap[$currentDatePtr]) ? $existingNetValueMap[$currentDatePtr] : null;
            
            // 如果非强制更新模式，并且记录已存在，则跳过
            if ($existingRecord && !$forceUpdate) {
                // 使用已存在的记录值继续后续计算
                $prevAsset = floatval($existingRecord['total_asset']);
                $prevShares = floatval($existingRecord['total_shares']);
                $prevNetValueVal = floatval($existingRecord['net_value']);
                
                $currentDatePtr = date('Y-m-d', strtotime($currentDatePtr . ' +1 day'));
                continue;
            }
            
            $currentAsset = isset($assetMap[$currentDatePtr]) ? $assetMap[$currentDatePtr] : $prevAsset;
            $currentNetAmount = isset($transferMap[$currentDatePtr]) ? $transferMap[$currentDatePtr] : 0;
            
            if ($prevShares > 0) {
                $newNetValue = ($currentAsset - $currentNetAmount) / $prevShares;
            } else {
                $newNetValue = $prevNetValueVal;
            }
            
            if ($newNetValue <= 0) {
                $newNetValue = $prevNetValueVal > 0 ? $prevNetValueVal : 1.0;
            }
            
            $newShares = $currentNetAmount / $newNetValue + $prevShares;
            
            // 只在强制更新模式或记录不存在时更新/插入
            if ($existingRecord && $forceUpdate) {
                Db::table('net_values')
                    ->where('id', $existingRecord['id'])
                    ->update([
                        'net_value' => round($newNetValue, 5),
                        'total_shares' => round($newShares, 2),
                        'total_asset' => $currentAsset
                    ]);
            } else if (!$existingRecord) {
                Db::table('net_values')->insert([
                    'user_id' => $userId,
                    'value_date' => $currentDatePtr,
                    'net_value' => round($newNetValue, 5),
                    'total_shares' => round($newShares, 2),
                    'total_asset' => $currentAsset,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
            
            $prevAsset = $currentAsset;
            $prevShares = $newShares;
            $prevNetValueVal = $newNetValue;
            
            $currentDatePtr = date('Y-m-d', strtotime($currentDatePtr . ' +1 day'));
        }
        
        // 如果是强制更新模式，同时更新daily_assets表的net_value字段
        if ($forceUpdate) {
            self::syncNetValueToDailyAssets($userId);
        }
        
        return true;
    }
    
    /**
     * 将net_values表的净值同步到daily_assets表
     */
    private static function syncNetValueToDailyAssets($userId)
    {
        $netValues = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();
        
        $netValueMap = [];
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
        }
        
        $assets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->select()
            ->toArray();
        
        foreach ($assets as $asset) {
            $date = $asset['asset_date'];
            $netValue = isset($netValueMap[$date]) ? $netValueMap[$date] : 0;
            
            Db::table('daily_assets')
                ->where('id', $asset['id'])
                ->update([
                    'net_value' => round($netValue, 5),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
        }
    }
    
    public static function updateToday($userId)
    {
        $currentDate = date('Y-m-d');
        
        $dayOfWeek = date('N', strtotime($currentDate));
        if ($dayOfWeek >= 6) {
            return false;
        }
        
        $transferRecords = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->field('transfer_date, 
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE 0 END) as total_in,
                SUM(CASE WHEN transfer_type = "out" THEN amount ELSE 0 END) as total_out,
                SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
            ->group('transfer_date')
            ->order('transfer_date', 'asc')
            ->select()
            ->toArray();
        
        if (empty($transferRecords)) {
            return false;
        }
        
        $transferMap = [];
        foreach ($transferRecords as $record) {
            $transferMap[$record['transfer_date']] = floatval($record['net_amount']);
        }
        
        $assetRecords = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $assetMap = [];
        foreach ($assetRecords as $record) {
            $assetMap[$record['asset_date']] = floatval($record['total_asset']);
        }
        
        $prevNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', '<', $currentDate)
            ->order('value_date', 'desc')
            ->find();
        
        if (!$prevNetValue) {
            return self::generateForUser($userId);
        }
        
        $prevAsset = floatval($prevNetValue['total_asset']);
        $prevShares = floatval($prevNetValue['total_shares']);
        $prevNetValueVal = floatval($prevNetValue['net_value']);
        
        $currentAsset = isset($assetMap[$currentDate]) ? $assetMap[$currentDate] : $prevAsset;
        $currentNetAmount = isset($transferMap[$currentDate]) ? $transferMap[$currentDate] : 0;
        
        if ($prevShares > 0) {
            $newNetValue = ($currentAsset - $currentNetAmount) / $prevShares;
        } else {
            $newNetValue = $prevNetValueVal;
        }
        
        if ($newNetValue <= 0) {
            $newNetValue = $prevNetValueVal > 0 ? $prevNetValueVal : 1.0;
        }
        
        $newShares = $currentNetAmount / $newNetValue + $prevShares;
        
        $existingRecord = Db::table('net_values')
            ->where('user_id', $userId)
            ->where('value_date', $currentDate)
            ->find();
        
        if ($existingRecord) {
            Db::table('net_values')
                ->where('id', $existingRecord['id'])
                ->update([
                    'net_value' => round($newNetValue, 5),
                    'total_shares' => round($newShares, 2),
                    'total_asset' => $currentAsset
                ]);
        } else {
            Db::table('net_values')->insert([
                'user_id' => $userId,
                'value_date' => $currentDate,
                'net_value' => round($newNetValue, 5),
                'total_shares' => round($newShares, 2),
                'total_asset' => $currentAsset,
                'created_at' => date('Y-m-d H:i:s')
            ]);
        }
        
        return true;
    }
}
