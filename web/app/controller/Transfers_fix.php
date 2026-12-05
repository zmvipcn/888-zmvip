    private function getInvestorAssetRecords($managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal)
    {
        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return [];
        }

        $transfers = Db::table('transfers')
            ->where('from_user_id', $investorId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate)
            ->order('transfer_date', 'asc')
            ->field('transfer_date, transfer_type, shares, amount')
            ->select()
            ->toArray();
        
        if (empty($transfers)) {
            return [];
        }

        $amountInByDate = [];
        $amountOutByDate = [];
        $sharesInByDate = [];
        $principalByDate = [];
        foreach ($transfers as $t) {
            $date = $t['transfer_date'];
            if (!isset($amountInByDate[$date])) {
                $amountInByDate[$date] = 0;
                $amountOutByDate[$date] = 0;
                $sharesInByDate[$date] = 0;
                $principalByDate[$date] = 0;
            }
            if ($t['transfer_type'] == 'in') {
                $amountInByDate[$date] += floatval($t['amount']);
                $sharesInByDate[$date] += floatval($t['shares']);
                $principalByDate[$date] += floatval($t['amount']);
            } else {
                $amountOutByDate[$date] += floatval($t['amount']);
                $principalByDate[$date] -= floatval($t['amount']);
            }
        }

        $records = [];
        $previousNetValue = null;
        $previousTotalAsset = null;
        $previousShares = 0;
        $previousPrincipal = 0;
        $stoppedRecording = false;

        foreach ($netValues as $index => $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);
            
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            if ($todayAmountIn > 0) {
                $stoppedRecording = false;
            }
            
            if ($stoppedRecording) {
                continue;
            }
            
            $currentShares = $previousShares;
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    $currentShares = $previousShares + $todaySharesIn;
                    $currentPrincipal = $previousPrincipal + $todayAmountIn;
                } else if ($netAmount < 0) {
                    if ($previousTotalAsset > 0) {
                        $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                        $currentShares = $previousShares * $ratio;
                        $currentPrincipal = $previousPrincipal * $ratio;
                    }
                }
            }
            
            $fundTotalAsset = $currentShares * $currentNetValue;
            
            $fundProfit = $fundTotalAsset - $currentPrincipal;
            $investorProfit = $fundProfit * $shareRatio;
            $investorTotalAsset = $currentPrincipal + $investorProfit;

            $isZeroShares = round($currentShares, 2) <= 0;

            $record = [
                'date' => $currentDate,
                'net_value' => $currentNetValue,
                'shares' => round($currentShares, 2),
                'principal' => round($currentPrincipal, 2),
                'total_asset' => $investorTotalAsset,
                'daily_profit' => null,
                'daily_rate' => null,
            ];

            if ($previousNetValue !== null && $previousTotalAsset !== null) {
                $dailyProfit = $investorTotalAsset - $previousTotalAsset - $todayNetPrincipalIn;
                
                $dailyRate = $previousTotalAsset > 0
                    ? round($dailyProfit / $previousTotalAsset * 100, 2)
                    : 0;
                
                $record['daily_profit'] = $dailyProfit;
                $record['daily_rate'] = $dailyRate;
            }

            $records[] = $record;

            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousNetValue = $currentNetValue;
            $previousTotalAsset = $investorTotalAsset;
            $previousShares = $currentShares;
            $previousPrincipal = $currentPrincipal;
        }

        return array_reverse($records);
    }

    private function calculateTransferShares($managerId, $investorId, $startDate, $shareRatio)
    {
        $transfers = Db::table('transfers')
            ->where('from_user_id', $investorId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate)
            ->order('transfer_date', 'asc')
            ->order('created_at', 'asc')
            ->select()
            ->toArray();

        if (empty($transfers)) {
            return [];
        }

        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return [];
        }

        $netValueMap = [];
        foreach ($netValues as $nv) {
            $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
        }

        $amountInByDate = [];
        $amountOutByDate = [];
        $sharesInByDate = [];
        $principalByDate = [];
        foreach ($transfers as $t) {
            $date = $t['transfer_date'];
            if (!isset($amountInByDate[$date])) {
                $amountInByDate[$date] = 0;
                $amountOutByDate[$date] = 0;
                $sharesInByDate[$date] = 0;
                $principalByDate[$date] = 0;
            }
            if ($t['transfer_type'] == 'in') {
                $amountInByDate[$date] += floatval($t['amount']);
                $principalByDate[$date] += floatval($t['amount']);
            } else {
                $amountOutByDate[$date] += floatval($t['amount']);
                $principalByDate[$date] -= floatval($t['amount']);
            }
        }

        $assetRecords = [];
        $previousShares = 0;
        $previousTotalAsset = 0;
        $previousPrincipal = 0;

        foreach ($netValues as $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);
            
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            $currentShares = $previousShares;
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    $currentShares = $previousShares + ($todayAmountIn / $currentNetValue);
                    $currentPrincipal = $previousPrincipal + $todayAmountIn;
                } else if ($netAmount < 0 && $previousTotalAsset > 0) {
                    $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                    $currentShares = $previousShares * $ratio;
                    $currentPrincipal = $previousPrincipal * $ratio;
                }
            }
            
            $fundTotalAsset = $currentShares * $currentNetValue;
            $fundProfit = $fundTotalAsset - $currentPrincipal;
            $investorProfit = $fundProfit * $shareRatio;
            $investorTotalAsset = $currentPrincipal + $investorProfit;
            
            $assetRecords[$currentDate] = [
                'shares' => round($currentShares, 2),
                'total_asset' => round($investorTotalAsset, 2),
                'net_value' => $currentNetValue
            ];
            
            $previousShares = $currentShares;
            $previousTotalAsset = $investorTotalAsset;
            $previousPrincipal = $currentPrincipal;
        }

        $assetDates = array_keys($assetRecords);
        
        $transferShares = [];
        $runningRemainingShares = 0;
        $lastProcessedDate = null;
        
        foreach ($transfers as $t) {
            $transferDate = $t['transfer_date'];
            $amount = floatval($t['amount']);
            $transferType = $t['transfer_type'];
            
            if ($lastProcessedDate !== null && $transferDate === $lastProcessedDate) {
                $baseShares = $runningRemainingShares;
                $baseTotalAsset = $runningTotalAsset;
            } else {
                $previousDate = null;
                foreach ($assetDates as $date) {
                    if ($date < $transferDate) {
                        $previousDate = $date;
                    } else {
                        break;
                    }
                }
                
                $baseShares = 0;
                $baseTotalAsset = 0;
                if ($previousDate && isset($assetRecords[$previousDate])) {
                    $baseShares = $assetRecords[$previousDate]['shares'];
                    $baseTotalAsset = $assetRecords[$previousDate]['total_asset'];
                }
                
                $runningRemainingShares = $baseShares;
                $runningTotalAsset = $baseTotalAsset;
                $lastProcessedDate = $transferDate;
            }
            
            $prevNetValue = 1;
            if (isset($assetRecords[$lastProcessedDate])) {
                $prevNetValue = $assetRecords[$lastProcessedDate]['net_value'];
            }
            
            $currentNetValue = isset($netValueMap[$transferDate]) ? $netValueMap[$transferDate] : 1;
            
            if ($transferType == 'in') {
                $pricePerShare = $currentNetValue;
                $shares = $amount / $currentNetValue;
                $remainingShares = $runningRemainingShares + $shares;
            } else {
                $pricePerShare = $prevNetValue;
                if ($runningTotalAsset > 0) {
                    $shares = $runningRemainingShares * ($amount / $runningTotalAsset);
                } else {
                    $shares = 0;
                }
                $remainingShares = $runningRemainingShares - $shares;
            }
            
            $fundTotalAssetAfter = $remainingShares * $currentNetValue;
            $fundProfitAfter = $fundTotalAssetAfter - 0;
            $investorProfitAfter = $fundProfitAfter * $shareRatio;
            $investorTotalAssetAfter = 0 + $investorProfitAfter;
            
            $runningRemainingShares = $remainingShares;
            $runningTotalAsset = max($investorTotalAssetAfter, $runningTotalAsset);
            
            $transferShares[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare,
                'previous_shares' => $baseShares,
                'previous_total_asset' => $baseTotalAsset,
                'previous_date' => $lastProcessedDate
            ];
        }

        return $transferShares;
    }

    private function calculateMyTransfersShares($managerId, $transfers)
    {
        if (empty($transfers)) {
            return [];
        }

        $originalOrder = array_column($transfers, 'id');
        usort($transfers, function($a, $b) {
            if ($a['transfer_date'] !== $b['transfer_date']) {
                return strcmp($a['transfer_date'], $b['transfer_date']);
            }
            return $a['id'] - $b['id'];
        });

        $result = [];
        
        $investorCache = [];

        foreach ($transfers as $t) {
            $investorId = $t['from_user_id'];
            $transferDate = $t['transfer_date'];
            $transferType = $t['transfer_type'];
            $amount = floatval($t['amount']);

            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $investorId)
                ->where('status', 'active')
                ->find();

            if (!$profitSharing) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $startDate = $profitSharing['start_date'];
            $shareRatio = floatval($profitSharing['share_ratio']) / 100;

            if (!isset($investorCache[$investorId])) {
                $netValues = Db::table('net_values')
                    ->where('user_id', $managerId)
                    ->where('value_date', '>=', $startDate)
                    ->order('value_date', 'asc')
                    ->select()
                    ->toArray();

                if (empty($netValues)) {
                    $investorCache[$investorId] = ['empty' => true];
                    $result[$t['id']] = [
                        'shares' => floatval($t['shares']),
                        'remaining_shares' => 0,
                        'net_value' => floatval($t['price_per_share'])
                    ];
                    continue;
                }

                $netValueMap = [];
                foreach ($netValues as $nv) {
                    $netValueMap[$nv['value_date']] = floatval($nv['net_value']);
                }

                $allTransfers = Db::table('transfers')
                    ->where('from_user_id', $investorId)
                    ->where('to_user_id', $managerId)
                    ->where('confirmed', 1)
                    ->where('transfer_date', '>=', $startDate)
                    ->order('transfer_date', 'asc')
                    ->select()
                    ->toArray();

                $amountInByDate = [];
                $amountOutByDate = [];
                $sharesInByDate = [];
                foreach ($allTransfers as $at) {
                    $date = $at['transfer_date'];
                    if (!isset($amountInByDate[$date])) {
                        $amountInByDate[$date] = 0;
                        $amountOutByDate[$date] = 0;
                        $sharesInByDate[$date] = 0;
                    }
                    if ($at['transfer_type'] == 'in') {
                        $amountInByDate[$date] += floatval($at['amount']);
                        $sharesInByDate[$date] += floatval($at['shares']);
                    } else {
                        $amountOutByDate[$date] += floatval($at['amount']);
                    }
                }

                $assetRecords = [];
                $previousShares = 0;
                $previousTotalAsset = 0;
                $previousPrincipal = 0;

                foreach ($netValues as $nv) {
                    $currentDate = $nv['value_date'];
                    $currentNetValue = floatval($nv['net_value']);

                    $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
                    $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
                    $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;

                    $currentShares = $previousShares;
                    $currentPrincipal = $previousPrincipal;

                    if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                        $netAmount = $todayAmountIn - $todayAmountOut;

                        if ($netAmount > 0) {
                            $currentShares = $previousShares + $todaySharesIn;
                            $currentPrincipal = $previousPrincipal + $todayAmountIn;
                        } else if ($netAmount < 0 && $previousTotalAsset > 0) {
                            $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                            $currentShares = $previousShares * $ratio;
                            $currentPrincipal = $previousPrincipal * $ratio;
                        }
                    }

                    $fundTotalAsset = $currentShares * $currentNetValue;
                    $fundProfit = $fundTotalAsset - $currentPrincipal;
                    $investorProfit = $fundProfit * $shareRatio;
                    $investorTotalAsset = $currentPrincipal + $investorProfit;

                    $assetRecords[$currentDate] = [
                        'shares' => round($currentShares, 2),
                        'total_asset' => round($investorTotalAsset, 2),
                        'net_value' => $currentNetValue
                    ];

                    $previousShares = $currentShares;
                    $previousTotalAsset = $investorTotalAsset;
                    $previousPrincipal = $currentPrincipal;
                }

                $investorCache[$investorId] = [
                    'empty' => false,
                    'netValueMap' => $netValueMap,
                    'assetRecords' => $assetRecords,
                    'runningShares' => [],
                    'runningTotalAsset' => []
                ];
            }

            if ($investorCache[$investorId]['empty']) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $netValueMap = $investorCache[$investorId]['netValueMap'];
            $assetRecords = $investorCache[$investorId]['assetRecords'];

            if (isset($investorCache[$investorId]['runningShares'][$transferDate])) {
                $baseShares = $investorCache[$investorId]['runningShares'][$transferDate];
                $baseTotalAsset = $investorCache[$investorId]['runningTotalAsset'][$transferDate];
            } else {
                $assetDates = array_keys($assetRecords);
                $previousDate = null;
                foreach ($assetDates as $date) {
                    if ($date < $transferDate) {
                        $previousDate = $date;
                    } else {
                        break;
                    }
                }

                $baseShares = 0;
                $baseTotalAsset = 0;
                if ($previousDate && isset($assetRecords[$previousDate])) {
                    $baseShares = $assetRecords[$previousDate]['shares'];
                    $baseTotalAsset = $assetRecords[$previousDate]['total_asset'];
                }
                
                $investorCache[$investorId]['runningShares'][$transferDate] = $baseShares;
                $investorCache[$investorId]['runningTotalAsset'][$transferDate] = $baseTotalAsset;
            }

            $runningShares = $investorCache[$investorId]['runningShares'][$transferDate];
            $runningTotalAsset = $investorCache[$investorId]['runningTotalAsset'][$transferDate];

            $prevNetValue = 1;
            $prevDateForNv = null;
            $assetDates = array_keys($assetRecords);
            foreach ($assetDates as $date) {
                if ($date <= $transferDate) {
                    $prevDateForNv = $date;
                } else {
                    break;
                }
            }
            if ($prevDateForNv && isset($assetRecords[$prevDateForNv])) {
                $prevNetValue = $assetRecords[$prevDateForNv]['net_value'];
            }

            $currentNetValue = isset($netValueMap[$transferDate]) ? $netValueMap[$transferDate] : 1;

            if ($transferType == 'in') {
                $pricePerShare = $currentNetValue;
                $shares = $amount / $currentNetValue;
                $remainingShares = $runningShares + $shares;
            } else {
                $pricePerShare = $prevNetValue;
                if ($runningTotalAsset > 0) {
                    $shares = $runningShares * ($amount / $runningTotalAsset);
                } else {
                    $shares = 0;
                }
                $remainingShares = $runningShares - $shares;
            }

            $fundTotalAssetAfter = $remainingShares * $currentNetValue;
            $fundProfitAfter = $fundTotalAssetAfter - 0;
            $investorProfitAfter = $fundProfitAfter * $shareRatio;
            $investorTotalAssetAfter = 0 + $investorProfitAfter;

            $investorCache[$investorId]['runningShares'][$transferDate] = $remainingShares;
            $investorCache[$investorId]['runningTotalAsset'][$transferDate] = max($investorTotalAssetAfter, $runningTotalAsset);

            $result[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare
            ];
        }

        $orderedResult = [];
        foreach ($originalOrder as $id) {
            if (isset($result[$id])) {
                $orderedResult[$id] = $result[$id];
            }
        }

        return $orderedResult;
    }
}
