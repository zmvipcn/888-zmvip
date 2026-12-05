                    'phone' => $investor['phone'],
                    'email' => $investor['email'],
                    'start_date' => $investor['start_date'],
                    'share_ratio' => floatval($investor['share_ratio']),
                    'status' => $investor['status'],
                    'principal' => $latestAsset['principal'],
                    'total_shares' => $latestAsset['shares'],
                    'total_asset' => $latestAsset['total_asset'],
                    'profit' => $latestAsset['total_asset'] - $latestAsset['principal'],
                    'created_at' => $investor['created_at']
                ];
            } else {
                $data[] = [
                    'id' => $investor['id'],
                    'investor_id' => $investor['investor_id'],
                    'manager_id' => $investor['manager_id'],
                    'username' => $investor['username'],
                    'real_name' => $investor['real_name'],
                    'phone' => $investor['phone'],
                    'email' => $investor['email'],
                    'start_date' => $investor['start_date'],
                    'share_ratio' => floatval($investor['share_ratio']),
                    'status' => $investor['status'],
                    'principal' => $principal,
                    'total_shares' => $totalShares,
                    'total_asset' => 0,
                    'profit' => 0,
                    'created_at' => $investor['created_at']
                ];
            }
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function getInvestRecords()
    {
        return $this->getMyFundRecords();
    }

    public function getMyFundRecords()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getMyFundRecords] userId={$userId} START\n", FILE_APPEND);

        // 资金管理-投资记录：从transfers表获取所有我作为发起方(from)的投资人
        // 按 to_user_id 分组，不依赖profit_sharing表
        $investorIds = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('confirmed', 1)
            ->group('to_user_id')
            ->column('to_user_id');

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getMyFundRecords] investorIds count=" . count($investorIds) . " ids=" . json_encode($investorIds) . "\n", FILE_APPEND);

        $fundRecords = [];

        foreach ($investorIds as $investorId) {
            $user = Db::table('users')
                ->where('id', $investorId)
                ->field('id, username, real_name')
                ->find();

            if (!$user) continue;

            // 查找profit_sharing关系获取分成比例和开始日期
            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $userId)
                ->where('investor_id', $investorId)
                ->find();

            $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 0.5;
            $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';

            // 计算转入转出
            $amountIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->sum('amount');

            $sharesIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->sum('shares');

            $principal = floatval($amountIn) - floatval($amountOut);
            $totalShares = floatval($sharesIn) - floatval($sharesOut);

            $assetRecords = $this->getInvestorAssetRecords($userId, $investorId, $startDate, $totalShares, $shareRatio, $principal);

            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];
                $fundRecords[] = [
                    'id' => $investorId,
                    'manager_id' => $investorId,
                    'real_name' => $user['real_name'] ?: $user['username'],
                    'username' => $user['username'],
                    'principal' => round($latestAsset['principal'], 2),
                    'shares' => round($latestAsset['shares'], 2),
                    'total_asset' => round($latestAsset['total_asset'], 2),
                    'profit' => round($latestAsset['total_asset'] - $latestAsset['principal'], 2),
                    'start_date' => $startDate,
                    'share_ratio' => $profitSharing ? $profitSharing['share_ratio'] : 50
                ];
            } else {
                $fundRecords[] = [
                    'id' => $investorId,
                    'manager_id' => $investorId,
                    'real_name' => $user['real_name'] ?: $user['username'],
                    'username' => $user['username'],
                    'principal' => round($principal, 2),
                    'shares' => round($totalShares, 2),
                    'total_asset' => 0,
                    'profit' => 0,
                    'start_date' => $startDate,
                    'share_ratio' => $profitSharing ? $profitSharing['share_ratio'] : 50
                ];
            }
        }

        return $this->jsonSuccess($fundRecords);
    }

    public function getHoldings()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 查询当前用户作为投资人的基金经理（包含自己）
        // 对应网站"对外投资"页面顶部卡片统计数据
        $managerIds = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->group('from_user_id')
            ->column('from_user_id');
        
        $holdings = [];
        
        if (!empty($managerIds)) {
            foreach ($managerIds as $managerId) {
                $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
                if ($manager) {
                    $profitSharing = Db::table('profit_sharing')
                        ->where('manager_id', $managerId)
                        ->where('investor_id', $userId)
                        ->where('status', 'active')
                        ->find();
                    $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
                    $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
                    
                    $amountIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $amountOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $sharesIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $sharesOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $principal = floatval($amountIn) - floatval($amountOut);
                    $shares = floatval($sharesIn) - floatval($sharesOut);
                    
                    $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal);
                    
                    if (!empty($assetRecords)) {
                        $latestAsset = $assetRecords[0];
                        $holdings[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $latestAsset['principal'],
                            'shares' => $latestAsset['shares'],
                            'total_asset' => $latestAsset['total_asset'],
                            'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
                        ];
                    } else {
                        $latestNetValue = Db::table('net_values')
                            ->where('user_id', $managerId)
                            ->order('value_date', 'desc')
                            ->find();
                        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
                        
                        $totalAsset = $shares * $currentNetValue;
                        $fundProfit = $totalAsset - $principal;
                        $investorProfit = $fundProfit * $shareRatio;
                        $investorTotalAsset = $principal + $investorProfit;
                        
                        $holdings[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $principal,
                            'shares' => $shares,
                            'total_asset' => $investorTotalAsset,
                            'profit' => $investorProfit
                        ];
                    }
                }
            }
        }
        
        return $this->jsonSuccess($holdings);
    }
    
    public function getProfitDetail()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 先刷新资产数据，确保所有收益数据都是最新的
        try {
            \app\service\AssetRefreshService::refreshAllData($userId);
        } catch (\Exception $e) {
            // 忽略刷新错误，继续返回现有数据
        }
        
        $allAssets = Db::table('daily_assets')
            ->where('user_id', $userId)
            ->order('asset_date', 'asc')
            ->select()
            ->toArray();
        
        $allAssetDates = array_column($allAssets, 'asset_date');
        $allTransferNetAmountData = [];
        if (!empty($allAssetDates)) {
            $allTransferStats = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('confirmed', 1)
                ->whereIn('transfer_date', $allAssetDates)
                ->field('transfer_date, 
                    SUM(CASE WHEN transfer_type = "in" THEN amount ELSE -amount END) as net_amount')
                ->group('transfer_date')
                ->select()
                ->toArray();
            foreach ($allTransferStats as $item) {
                $allTransferNetAmountData[$item['transfer_date']] = floatval($item['net_amount']);
            }
        }
        
        $prevAsset = null;
        $allAssetsWithDailyProfit = [];
        foreach ($allAssets as $i => $asset) {
            $transferNetAmount = $allTransferNetAmountData[$asset['asset_date']] ?? 0;
            if ($prevAsset) {
                $asset['calculated_daily_profit'] = $asset['total_asset'] - $prevAsset['total_asset'] - $transferNetAmount;
                $asset['calculated_daily_rate'] = $prevAsset['total_asset'] > 0 
                    ? ($asset['calculated_daily_profit'] / $prevAsset['total_asset'] * 100) : 0;
            } else {
                $asset['calculated_daily_profit'] = 0;
                $asset['calculated_daily_rate'] = 0;
            }
            $allAssetsWithDailyProfit[] = $asset;
            $prevAsset = $asset;
        }
        
        $dailyProfitData = $this->calculateDailyProfit($allAssetsWithDailyProfit);
        $monthlyProfitData = $this->calculateMonthlyProfitList($allAssetsWithDailyProfit);
        $yearlyProfitData = $this->calculateYearlyProfitList($allAssetsWithDailyProfit);
        
        return $this->jsonSuccess([
            'dailyProfitData' => $dailyProfitData,
            'monthlyProfitData' => $monthlyProfitData,
            'yearlyProfitData' => $yearlyProfitData
        ]);
    }
    
    private function calculateDailyProfit($assets)
    {
        $monthlyData = [];
        
        foreach ($assets as $asset) {
            $date = $asset['asset_date'];
            $yearMonth = substr($date, 0, 7);
            $day = (int)substr($date, 8, 2);
            
            if (!isset($monthlyData[$yearMonth])) {
                $monthlyData[$yearMonth] = [
                    'year_month' => $yearMonth,
                    'year' => substr($yearMonth, 0, 4),
                    'month' => substr($yearMonth, 5, 2),
                    'days' => []
                ];
            }
            
            $monthlyData[$yearMonth]['days'][$day] = [
                'date' => $date,
                'day' => $day,
                'profit' => $asset['calculated_daily_profit'] ?? $asset['daily_profit']
            ];
        }
        
        foreach ($monthlyData as $yearMonth => &$data) {
            $calendar = [];
            $year = (int)$data['year'];
            $month = (int)$data['month'];
            
            $firstDay = new \DateTime("$year-$month-01");
            $totalDays = (int)$firstDay->format('t');
            
            $firstDayWeek = (int)$firstDay->format('N');
            
            $prevMonth = clone $firstDay;
            $prevMonth->modify('-1 month');
            $prevMonthDays = (int)$prevMonth->format('t');
            $prevYearMonth = $prevMonth->format('Y-m');
            
            $weekRow = 0;
            
            if ($firstDayWeek < 6) {
                $calendar[$weekRow] = [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 'week' => 0];
                
                for ($dow = 1; $dow < $firstDayWeek; $dow++) {
                    $prevDay = $prevMonthDays - $firstDayWeek + $dow + 1;
                    $prevProfit = 0;
                    if (isset($monthlyData[$prevYearMonth]) && isset($monthlyData[$prevYearMonth]['days'][$prevDay])) {
                        $prevProfit = $monthlyData[$prevYearMonth]['days'][$prevDay]['profit'];
                    }
                    $calendar[$weekRow][$dow] = [
                        'day' => $prevDay,
                        'profit' => $prevProfit,
                        'is_current_month' => false
                    ];
                    $calendar[$weekRow]['week'] += $prevProfit;
                }
            }
            
            for ($d = 1; $d <= $totalDays; $d++) {
                $currentDate = new \DateTime("$year-$month-" . str_pad($d, 2, '0', STR_PAD_LEFT));
                $dayOfWeek = (int)$currentDate->format('N');
                
                if ($dayOfWeek > 5) {
                    continue;
                }
                
                if (!isset($calendar[$weekRow])) {
                    $calendar[$weekRow] = [1 => null, 2 => null, 3 => null, 4 => null, 5 => null, 'week' => 0];
                }
                
                $profit = isset($data['days'][$d]) ? $data['days'][$d]['profit'] : 0;
                $calendar[$weekRow][$dayOfWeek] = [
                    'day' => $d,
                    'profit' => $profit,
                    'is_current_month' => true
                ];
                $calendar[$weekRow]['week'] += $profit;
                
                if ($dayOfWeek === 5) {
                    $weekRow++;
                }
            }
            
            $data['calendar'] = $calendar;
        }
        unset($data);
        
        krsort($monthlyData);
        
        return array_values($monthlyData);
    }
    
    private function calculateMonthlyProfitList($assets)
    {
        $monthlyData = [];
        
        foreach ($assets as $asset) {
            $yearMonth = substr($asset['asset_date'], 0, 7);
            
            if (!isset($monthlyData[$yearMonth])) {
                $monthlyData[$yearMonth] = [
                    'year_month' => $yearMonth,
                    'year' => substr($yearMonth, 0, 4),
                    'month' => substr($yearMonth, 5, 2),
                    'profit' => 0,
                    'days' => 0
                ];
            }
            
            $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
            $monthlyData[$yearMonth]['profit'] += $dailyProfit;
            $monthlyData[$yearMonth]['days']++;
        }
        
        krsort($monthlyData);
        
        return array_values($monthlyData);
    }
    
    private function calculateYearlyProfitList($assets)
    {
        $yearlyProfits = [];
        
        foreach ($assets as $asset) {
            $year = substr($asset['asset_date'], 0, 4);
            
            if (!isset($yearlyProfits[$year])) {
                $yearlyProfits[$year] = [
                    'year' => $year,
                    'profit' => 0
                ];
            }
            
            $dailyProfit = isset($asset['calculated_daily_profit']) ? $asset['calculated_daily_profit'] : $asset['daily_profit'];
            $yearlyProfits[$year]['profit'] += $dailyProfit;
        }
        
        krsort($yearlyProfits);
        
        return array_values($yearlyProfits);
    }
    
    public function getPersonalInvestStats()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        // 查询当前用户作为投资人的基金经理（包含自己）
        // 对应网站"对外投资"页面顶部卡片统计数据
        $managerIds = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->group('from_user_id')
            ->column('from_user_id');

        $totalAsset = 0;
        $totalPrincipal = 0;
        $totalProfit = 0;
        $totalDailyProfit = 0;
        
        if (!empty($managerIds)) {
            foreach ($managerIds as $managerId) {
                $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
                if ($manager) {
                    $profitSharing = Db::table('profit_sharing')
                        ->where('manager_id', $managerId)
                        ->where('investor_id', $userId)
                        ->where('status', 'active')
                        ->find();
                    $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
                    $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';
                    
                    $amountIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');

                    $amountOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');

                    $sharesIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');

                    $sharesOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');

                    $principal = floatval($amountIn) - floatval($amountOut);
                    $shares = floatval($sharesIn) - floatval($sharesOut);
                    
                    $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal);
                    
                    $dailyProfit = 0;
                    
                    if (!empty($assetRecords)) {
                        $latestAsset = $assetRecords[0];
                        $dailyProfit = $latestAsset['daily_profit'] ?? 0;
                        
                        $totalAsset += $latestAsset['total_asset'];
                        $totalPrincipal += $latestAsset['principal'];
                        $totalProfit += $latestAsset['total_asset'] - $latestAsset['principal'];
                        $totalDailyProfit += $dailyProfit;
                    }
                }
            }
        }
        
        return $this->jsonSuccess([
            'total_asset' => $totalAsset,
            'total_principal' => $totalPrincipal,
            'total_profit' => $totalProfit,
            'total_daily_profit' => $totalDailyProfit
        ]);
    }
    
    public function getMyInvestFunds()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();

        // 查询当前用户作为投资人的转账记录，按基金经理(from_user_id)分组
        // 对应网站"对外投资-我的对外投资基金"列表（包含自己）
        $managerIds = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->group('from_user_id')
            ->column('from_user_id');

        $investRecords = [];

        if (!empty($managerIds)) {
            foreach ($managerIds as $managerId) {
                $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
                if ($manager) {
                    $profitSharing = Db::table('profit_sharing')
                        ->where('manager_id', $managerId)
                        ->where('investor_id', $userId)
                        ->where('status', 'active')
                        ->find();
                    $shareRatio = $profitSharing ? floatval($profitSharing['share_ratio']) / 100 : 1;
                    $startDate = $profitSharing ? $profitSharing['start_date'] : '1970-01-01';

                    // 用户作为投资人，资金是从经理转入的
                    $amountIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');

                    $amountOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');

                    $sharesIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');

                    $sharesOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $managerId)
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');

                    $principal = floatval($amountIn) - floatval($amountOut);
                    $shares = floatval($sharesIn) - floatval($sharesOut);

                    $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal);
                    
                    if (!empty($assetRecords)) {
                        $latestAsset = $assetRecords[0];
                        $investRecords[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $latestAsset['principal'],
                            'shares' => $latestAsset['shares'],
                            'total_asset' => $latestAsset['total_asset'],
                            'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
                        ];
                    } else {
                        $latestNetValue = Db::table('net_values')
                            ->where('user_id', $managerId)
                            ->order('value_date', 'desc')
                            ->find();
                        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
                        
                        $totalAsset = $shares * $currentNetValue;
                        $fundProfit = $totalAsset - $principal;
                        $investorProfit = $fundProfit * $shareRatio;
                        $investorTotalAsset = $principal + $investorProfit;
                        
                        $investRecords[] = [
                            'manager_id' => $managerId,
                            'real_name' => $manager['real_name'],
                            'username' => $manager['username'],
                            'principal' => $principal,
                            'shares' => $shares,
                            'total_asset' => $investorTotalAsset,
                            'profit' => $investorProfit
                        ];
                    }
                }
            }
        }
        
        return $this->jsonSuccess($investRecords);
    }
    
    public function getPersonalInvestTransfers()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $confirmedTransfers = \think\facade\Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.to_user_id = u.id')
            ->where('t.from_user_id', $userId)
            ->where('t.confirmed', 1)
            ->field('t.*, u.real_name as to_name, u.username as to_username')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit(50)
            ->select()
            ->toArray();
        
        // 计算份额
        $confirmedTransfersCalc = $this->calculateConfirmedTransfersShares($userId, $confirmedTransfers);
        
        // 转换为前端需要的格式
        $result = [];
        foreach ($confirmedTransfers as $record) {
            $transferType = $record['transfer_type'];
            $transferId = $record['id'];
            
            // 获取计算后的份额数据
            $calcData = isset($confirmedTransfersCalc[$transferId]) ? $confirmedTransfersCalc[$transferId] : null;
            $shares = $calcData ? floatval($calcData['shares']) : floatval($record['shares']);
            $remainingShares = $calcData ? floatval($calcData['remaining_shares']) : floatval($record['remaining_shares']);
            $pricePerShare = $calcData ? floatval($calcData['net_value']) : floatval($record['price_per_share']);
            
            $result[] = [
                'id' => $record['id'],
                'from_user_id' => $record['from_user_id'],
                'to_user_id' => $record['to_user_id'],
                'transfer_date' => $record['transfer_date'],
                'transfer_type' => $transferType,
                'display_type' => $transferType,
                'amount' => floatval($record['amount']),
                'shares' => $shares,
                'remaining_shares' => $remainingShares,
                'price_per_share' => $pricePerShare,
                'notes' => $record['notes'] ?? '',
                'confirmed' => $record['confirmed'],
                'confirmed_at' => $record['confirmed_at'],
                'from_name' => '',
                'to_name' => $record['to_name'] ?? $record['to_username'] ?? 'ID:' . $record['to_user_id'],
                'is_incoming' => $transferType == 'in',
                'created_at' => $record['created_at']
            ];
        }
        
        return $this->jsonSuccess($result);
    }
    
    private function calculateConfirmedTransfersShares($investorId, $transfers)
    {
        if (empty($transfers)) {
            return [];
        }

        $result = [];

        foreach ($transfers as $t) {
            $managerId = $t['from_user_id'];
            $transferDate = $t['transfer_date'];
            $transferType = $t['transfer_type'];
            $amount = floatval($t['amount']);

            // 获取投资关系
            $profitSharing = \think\facade\Db::table('profit_sharing')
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

            // 获取净值记录
            $netValues = \think\facade\Db::table('net_values')
                ->where('user_id', $managerId)
                ->where('value_date', '>=', $startDate)
                ->where('value_date', '<=', $transferDate)
                ->order('value_date', 'asc')
                ->select()
                ->toArray();

            if (empty($netValues)) {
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

            // 获取转账记录
            $allTransfers = \think\facade\Db::table('transfers')
                ->where('from_user_id', $managerId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_date', '>=', $startDate)
                ->where('transfer_date', '<=', $transferDate)
                ->order('transfer_date', 'asc')
                ->select()
                ->toArray();

            // 按日期分组
            $amountInByDate = [];
            $amountOutByDate = [];
            foreach ($allTransfers as $at) {
                $date = $at['transfer_date'];
                if (!isset($amountInByDate[$date])) {
                    $amountInByDate[$date] = 0;
                    $amountOutByDate[$date] = 0;
                }
                if ($at['transfer_type'] == 'in') {
                    $amountInByDate[$date] += floatval($at['amount']);
                } else {
                    $amountOutByDate[$date] += floatval($at['amount']);
                }
            }

            // 先计算资产记录列表（每天的份额和总资产）
            $assetRecords = [];
            $previousShares = 0;
            $previousTotalAsset = 0;
            $previousPrincipal = 0;

            foreach ($netValues as $nv) {
                $currentDate = $nv['value_date'];
                $currentNetValue = floatval($nv['net_value']);
                
                $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
                $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
                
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

            // 获取所有资产记录日期，用于查找前一日
            $assetDates = array_keys($assetRecords);
            
            // 找到转账日期的前一日（在资产记录中）
            $previousDate = null;
            foreach ($assetDates as $date) {
                if ($date < $transferDate) {
                    $previousDate = $date;
                } else {
                    break;
                }
            }
            
            // 获取前一日份额和总资产
            $prevShares = 0;
            $prevTotalAsset = 0;
            $prevNetValue = 1;
            if ($previousDate && isset($assetRecords[$previousDate])) {
                $prevShares = $assetRecords[$previousDate]['shares'];
                $prevTotalAsset = $assetRecords[$previousDate]['total_asset'];
                $prevNetValue = $assetRecords[$previousDate]['net_value'];
            }
            
            // 获取当日净值
            $currentNetValue = isset($netValueMap[$transferDate]) ? $netValueMap[$transferDate] : 1;
            
            // 计算单价：转入时用当日净值，转出时用前一日净值
            if ($transferType == 'in') {
                $pricePerShare = $currentNetValue;
            } else {
                $pricePerShare = $prevNetValue;
            }
            
            if ($transferType == 'in') {
                // 转入：交易份额 = 转入金额 / 当日净值
                $shares = $amount / $currentNetValue;
                // 剩余份额 = 前一日份额 + 交易份额
                $remainingShares = $prevShares + $shares;
            } else {
                // 转出：交易份额 = 前一日份额 × (转出金额 / 前一日总资产)
                if ($prevTotalAsset > 0) {
                    $shares = $prevShares * ($amount / $prevTotalAsset);
                } else {
                    $shares = 0;
                }
                // 剩余份额 = 前一日份额 - 交易份额
                $remainingShares = $prevShares - $shares;
            }
            
            $result[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare,
                'previous_shares' => $prevShares,
                'previous_total_asset' => $prevTotalAsset,
                'previous_date' => $previousDate
            ];
        }

        return $result;
    }
    
    public function getUserInfo()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = intval($this->request->get('user_id', 0));
        if ($userId <= 0) {
            return $this->jsonError('无效的用户ID');
        }
        
        $user = Db::table('users')
            ->where('id', $userId)
            ->field('id, username, real_name, avatar, signature, second_password')
            ->find();
        
        if (!$user) {
            return $this->jsonError('用户不存在');
        }
        
        return $this->jsonSuccess([
            'id' => $user['id'],
            'username' => $user['username'],
            'realName' => $user['real_name'],
            'avatar' => $user['avatar'],
            'signature' => $user['signature'],
            'secondPassword' => $user['second_password']
        ]);
    }
    
    public function checkFriendStatus()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $currentUserId = $this->getUserId();
        $targetUserId = intval($this->request->get('user_id', 0));
        
        if ($targetUserId <= 0) {
            return $this->jsonError('无效的用户ID');
        }
        
        $isFriend = \think\facade\Db::table('user_friends')
            ->where(function($query) use ($currentUserId, $targetUserId) {
                $query->where('user_id', $currentUserId)
                      ->where('friend_id', $targetUserId);
            })
            ->whereOr(function($query) use ($currentUserId, $targetUserId) {
                $query->where('user_id', $targetUserId)
                      ->where('friend_id', $currentUserId);
            })
            ->where('status', 'accepted')
            ->find();
        
        return $this->jsonSuccess([
            'is_friend' => $isFriend ? true : false
        ]);
    }
    
    public function sendFriendRequest()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $currentUserId = $this->getUserId();
        $friendId = intval($this->request->post('friend_id', 0));
        
        if ($friendId <= 0 || $friendId == $currentUserId) {
            return $this->jsonError('无效的用户 ID！');
        }
        
        // 检查是否已经是好友
        $existingFriend = \think\facade\Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$currentUserId, $friendId, $friendId, $currentUserId])
            ->where('status', 'accepted')
            ->find();
        
        if ($existingFriend) {
            return $this->jsonError('已经是好友了！');
        }
        
        // 检查是否已经发送过申请
        $existingRequest = \think\facade\Db::table('user_friends')
            ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                [$currentUserId, $friendId, $friendId, $currentUserId])
            ->find();
        
        if ($existingRequest) {
            if ($existingRequest['user_id'] == $friendId && $existingRequest['friend_id'] == $currentUserId) {
                // 对方已经发送过申请，直接接受
                \think\facade\Db::table('user_friends')
                    ->where('id', $existingRequest['id'])
                    ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                            
                \think\facade\Db::table('user_friends')->insert([
                    'user_id' => $currentUserId,
                    'friend_id' => $friendId,
                    'status' => 'accepted',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ]);
                            
                logOperation('accept_friend', 'friends', "确认好友 ID: {$friendId}");
                return $this->jsonSuccess(null, '好友添加成功！');
            } else {
                return $this->jsonError('好友申请已发送，等待对方确认！');
            }
        }
        
        // 发送新的好友申请
        \think\facade\Db::table('user_friends')->insert([
            'user_id' => $currentUserId,
            'friend_id' => $friendId,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]);
        
        $currentUser = \think\facade\Db::table('users')->where('id', $currentUserId)->find();
        \app\service\NotificationService::notifyFriendRequest(
            $friendId, 
            $currentUserId, 
            $currentUser['real_name'] ?: $currentUser['username']
        );
        
        logOperation('send_friend_request', 'friends', "发送好友申请 ID: {$friendId}");
        return $this->jsonSuccess(null, '好友申请已发送，等待对方确认！');
    }
    
    public function getInvestFundDetail(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $managerId = intval($request->get('manager_id', 0));
        
        if ($managerId <= 0) {
            return $this->jsonError('无效的基金经理ID');
        }

        // 支持两种场景：
        // 1. 资金管理（我是经理）：检查我是否向该投资人转过账 (from=me, to=managerId)
        // 2. 对外投资（我是投资人）：检查该经理是否向我转过账 (from=managerId, to=me)
        $hasRelationAsManager = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasRelationAsInvestor = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        // 也检查profit_sharing表是否有直接的投资关系
        $hasProfitSharing = Db::table('profit_sharing')
            ->where(function($query) use ($userId, $managerId) {
                $query->where(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $userId)->where('investor_id', $managerId);
                })->whereOr(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $managerId)->where('investor_id', $userId);
                });
            })
            ->find();

        if (!$hasRelationAsManager && !$hasRelationAsInvestor && !$hasProfitSharing) {
            return $this->jsonError('不存在投资关系');
        }

        // 根据实际关系确定角色
        $isManager = $hasRelationAsManager || ($hasProfitSharing && $hasProfitSharing['manager_id'] == $userId);

        if ($isManager) {
            // 资金管理场景：我是经理(from)，对方是投资人(to)
            $queryFrom = $userId;
            $queryTo = $managerId;
            $netValueUserId = $userId;
        } else {
            // 对外投资场景：我是投资人(to)，对方是经理(from)
            $queryFrom = $managerId;
            $queryTo = $userId;
            $netValueUserId = $managerId;
        }

        $manager = Db::table('users')
            ->where('id', $managerId)
            ->field('id as manager_id, username, real_name')
            ->find();

        if (!$manager) {
            return $this->jsonError('基金经理不存在');
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $netValueUserId)
            ->where('investor_id', $isManager ? $managerId : $userId)
            ->where('status', 'active')
            ->find();

        $manager['share_ratio'] = $profitSharing ? $profitSharing['share_ratio'] : 50;
        $manager['start_date'] = $profitSharing ? $profitSharing['start_date'] : '-';

        $startDate = $manager['start_date'];

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $netValueUserId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        $amountIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $amountOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $sharesIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');

        $sharesOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);
        
        $shareRatio = floatval($manager['share_ratio']) / 100;
        $allAssetRecords = $this->getInvestorAssetRecords($netValueUserId, $isManager ? $managerId : $userId, $manager['start_date'], $shares, $shareRatio, $principal);
        
        $latestPrincipal = 0;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $dailyProfit = 0;
        $dailyRate = 0;
        
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            if (count($allAssetRecords) > 1) {
                $previousRecord = $allAssetRecords[1];
                $dailyProfit = $latestRecord['total_asset'] - $previousRecord['total_asset'];
                $dailyRate = $previousRecord['total_asset'] > 0
                    ? round(($latestRecord['total_asset'] - $previousRecord['total_asset']) / $previousRecord['total_asset'] * 100, 2)
                    : 0;
            }
        }
        
        $transfers = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->order('transfer_date', 'desc')
            ->order('created_at', 'desc')
            ->limit(50)
            ->select()
            ->toArray();
        
        return $this->jsonSuccess([
            'manager' => $manager,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'total_asset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'daily_profit' => $dailyProfit,
            'daily_rate' => $dailyRate,
            'current_net_value' => $currentNetValue,
            'transfers' => $transfers,
            'asset_records' => $allAssetRecords
        ]);
    }
    
    public function settings(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $action = $request->post('action', '');
        
        $user = \app\model\Users::find($userId);
        
        if ($action === 'update_profile') {
            $realName = sanitizeInput($request->post('real_name', ''));
            $signature = sanitizeInput($request->post('signature', ''));
            
            if (mb_strlen($signature, 'UTF-8') > 100) {
                return $this->jsonError('个性签名不能超过100个字！');
            }
            
            $updateData = [
                'real_name' => $realName,
                'signature' => $signature,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            
            $user->save($updateData);
            
            logOperation('update_profile', 'settings', '更新个人信息');
            return $this->jsonSuccess(null, '个人信息更新成功！');
        } elseif ($action === 'change_password') {
            $currentPassword = $request->post('current_password', '');
            $newPassword = $request->post('new_password', '');
            $confirmPassword = $request->post('confirm_password', '');
            
            if (!verifyPassword($currentPassword, $user->password)) {
                return $this->jsonError('当前密码错误！');
            } elseif (!validatePassword($newPassword)) {
                return $this->jsonError('新密码必须是 8-16 位字母和数字的组合！');
            } elseif ($newPassword !== $confirmPassword) {
                return $this->jsonError('两次输入的新密码不一致！');
            }
            
            $user->password = hashPassword($newPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('change_password', 'settings', '修改密码');
            return $this->jsonSuccess(null, '密码修改成功！');
        } elseif ($action === 'set_second_password') {
            $secondPassword = $request->post('second_password', '');
            $confirmSecondPassword = $request->post('confirm_second_password', '');
            
            if (!validateSecondPassword($secondPassword)) {
                return $this->jsonError('二次密码必须是 6 位纯数字！');
            } elseif ($secondPassword !== $confirmSecondPassword) {
                return $this->jsonError('两次输入的二次密码不一致！');
            }
            
            $user->second_password = hashPassword($secondPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('set_second_password', 'settings', '设置二次密码');
            return $this->jsonSuccess(null, '二次密码设置成功！');
        } elseif ($action === 'change_second_password') {
            $currentSecondPassword = $request->post('current_second_password', '');
            $secondPassword = $request->post('second_password', '');
            $confirmSecondPassword = $request->post('confirm_second_password', '');
            
            if (empty($user->second_password)) {
                return $this->jsonError('您还没有设置二次密码！');
            } elseif (!validateSecondPassword($currentSecondPassword)) {
                return $this->jsonError('当前二次密码必须是 6 位纯数字！');
            } elseif (!passwordVerify($currentSecondPassword, $user->second_password)) {
                return $this->jsonError('当前二次密码不正确！');
            } elseif (!validateSecondPassword($secondPassword)) {
                return $this->jsonError('新二次密码必须是 6 位纯数字！');
            } elseif ($secondPassword !== $confirmSecondPassword) {
                return $this->jsonError('两次输入的新二次密码不一致！');
            }
            
            $user->second_password = hashPassword($secondPassword);
            $user->updated_at = date('Y-m-d H:i:s');
            $user->save();
            
            logOperation('change_second_password', 'settings', '修改二次密码');
            return $this->jsonSuccess(null, '二次密码修改成功！');
        }
        
        return $this->jsonError('无效的操作');
    }
    
    public function getStockWatchlist()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $watchlist = Db::table('user_stocks')
            ->alias('us')
            ->leftJoin('stocks s', 'us.stock_code = s.stock_code')
            ->where('us.user_id', $userId)
            ->where('us.is_watchlist', 1)
            ->field('us.*, s.current_price, s.prev_close, s.open_price, s.high_price, s.low_price, 
                     s.change_percent, s.change_amount, s.volume, s.amount, s.last_update')
            ->order('us.created_at', 'desc')
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($watchlist);
    }
    
    public function getStockHoldings()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $holdings = Db::table('v_user_stock_summary')
            ->where('user_id', $userId)
            ->where('total_shares', '>', 0)
            ->order('market_value', 'desc')
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($holdings);
    }
    
    public function getStockTransactions()
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        
        $transactions = Db::table('transactions')
            ->where('user_id', $userId)
            ->order('trade_date', 'desc')
            ->order('id', 'desc')
            ->limit(50)
            ->select()
            ->toArray();
        
        return $this->jsonSuccess($transactions);
    }
    
    public function getIndices()
    {
        $indices = [];
        $indexCodes = ['sh000001', 'sz399001', 'sz399006'];
        
        $stockService = \app\service\StockService::getInstance();
        
        foreach ($indexCodes as $code) {
            $indexData = $stockService->getStockData($code);
            if ($indexData) {
                $indices[$code] = $indexData;
            }
        }
        
        return $this->jsonSuccess($indices);
    }
    
    public function searchUser(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $keyword = trim($request->get('keyword', ''));
        
        if (empty($keyword)) {
            return $this->jsonError('请输入搜索关键词');
        }
        
        $userId = $this->getUserId();
        
        $users = Db::table('users')
            ->where('id', '<>', $userId)
            ->where('status', 1)
            ->where(function($query) use ($keyword) {
                $query->where('id', 'like', "%{$keyword}%")
                      ->whereOr('username', 'like', "%{$keyword}%")
                      ->whereOr('phone', 'like', "%{$keyword}%")
                      ->whereOr('email', 'like', "%{$keyword}%")
                      ->whereOr('real_name', 'like', "%{$keyword}%");
            })
            ->limit(20)
            ->select()
            ->toArray();
        
        $data = [];
        foreach ($users as $user) {
            $data[] = [
                'id' => $user['id'],
                'username' => $user['username'],
                'realName' => $user['real_name'] ?? '',
                'avatar' => $user['avatar'] ?? '',
                'phone' => $user['phone'] ?? '',
                'email' => $user['email'] ?? '',
                'signature' => $user['signature'] ?? ''
            ];
        }
        
        return $this->jsonSuccess($data);
    }
    
    public function friends(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $action = $request->post('action', '');
        $userId = $this->getUserId();
        
        if ($action === 'add_friend') {
            $friendId = intval($request->post('friend_id', 0));
            $verification = $request->post('verification', '');
            
            if ($friendId > 0 && $friendId != $userId) {
                $existingFriend = Db::table('user_friends')
                    ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                        [$userId, $friendId, $friendId, $userId])
                    ->where('status', 'accepted')
                    ->find();
                
                if (!$existingFriend) {
                    $existingRequest = Db::table('user_friends')
                        ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                            [$userId, $friendId, $friendId, $userId])
                        ->find();
                        
                    if ($existingRequest) {
                        if ($existingRequest['user_id'] == $friendId && $existingRequest['friend_id'] == $userId) {
                            Db::table('user_friends')
                                ->where('id', $existingRequest['id'])
                                ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                            
                            Db::table('user_friends')->insert([
                                'user_id' => $userId,
                                'friend_id' => $friendId,
                                'status' => 'accepted',
                                'created_at' => date('Y-m-d H:i:s'),
                                'updated_at' => date('Y-m-d H:i:s')
                            ]);
                            
                            logOperation('accept_friend', 'friends', "确认好友 ID: {$friendId}");
                            return $this->jsonSuccess(null, '好友添加成功！');
                        } else {
                            return $this->jsonError('好友申请已发送，等待对方确认！');
                        }
                    } else {
                        Db::table('user_friends')->insert([
                            'user_id' => $userId,
                            'friend_id' => $friendId,
                            'status' => 'pending',
                            'created_at' => date('Y-m-d H:i:s'),
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);
                        
                        $currentUser = Db::table('users')->where('id', $userId)->find();
                        \app\service\NotificationService::notifyFriendRequest(
                            $friendId, 
                            $userId, 
                            $currentUser['real_name'] ?: $currentUser['username']
                        );
                        
                        logOperation('send_friend_request', 'friends', "发送好友申请 ID: {$friendId}");
                        return $this->jsonSuccess(null, '好友申请已发送，等待对方确认！');
                    }
                } else {
                    return $this->jsonError('已经是好友了！');
                }
            } else {
                return $this->jsonError('无效的用户 ID！');
            }
        } elseif ($action === 'remove_friend') {
            $friendId = intval($request->post('friend_id', 0));
            
            if ($friendId > 0) {
                Db::table('user_friends')
                    ->whereRaw('(user_id = ? AND friend_id = ?) OR (user_id = ? AND friend_id = ?)', 
                        [$userId, $friendId, $friendId, $userId])
                    ->delete();
                
                logOperation('remove_friend', 'friends', "删除好友 ID: {$friendId}");
                return $this->jsonSuccess(null, '好友删除成功！');
            }
        } elseif ($action === 'accept_friend_request') {
            $requestId = intval($request->post('request_id', 0));
            
            if ($requestId > 0) {
                $req = Db::table('user_friends')
                    ->where('id', $requestId)
                    ->where('friend_id', $userId)
                    ->where('status', 'pending')
                    ->find();
                
                if ($req) {
                    Db::table('user_friends')
                        ->where('id', $requestId)
                        ->update(['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')]);
                        
                    Db::table('user_friends')->insert([
                        'user_id' => $userId,
                        'friend_id' => $req['user_id'],
                        'status' => 'accepted',
                        'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    $currentUser = Db::table('users')->where('id', $userId)->find();
                    \app\service\NotificationService::notifyFriendAccepted(
                        $req['user_id'], 
                        $currentUser['real_name'] ?: $currentUser['username']
                    );
                    
                    logOperation('accept_friend_request', 'friends', "同意好友申请 ID: {$req['user_id']}");
                    return $this->jsonSuccess(null, '已同意好友申请！');
                } else {
                    return $this->jsonError('无效的好友申请！');
                }
            }
        } elseif ($action === 'reject_friend_request') {
            $requestId = intval($request->post('request_id', 0));
            
            if ($requestId > 0) {
                Db::table('user_friends')
                    ->where('id', $requestId)
                    ->where('friend_id', $userId)
                    ->delete();
                logOperation('reject_friend_request', 'friends', "拒绝好友申请 ID: {$requestId}");
                return $this->jsonSuccess(null, '已拒绝好友申请！');
            }
        }
        
        return $this->jsonError('无效的操作');
    }
    
    public function getTodoItems(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }
        
        $userId = $this->getUserId();
        $result = [];
        
        // 1. 好友申请
        $friendRequests = Db::table('user_friends')
            ->alias('uf')
            ->leftJoin('users u', 'uf.user_id = u.id')
            ->where('uf.friend_id', $userId)
            ->where('uf.status', 'pending')
            ->field('uf.id, uf.user_id, u.username, u.real_name, u.avatar, uf.created_at')
            ->order('uf.created_at', 'desc')
            ->select()
            ->toArray();
        
        foreach ($friendRequests as $req) {
            $result[] = [
                'type' => 'friend_request',
                'id' => $req['id'],
                'title' => '好友申请',
                'content' => ($req['real_name'] ?: $req['username']) . ' 申请添加您为好友',
                'user_id' => $req['user_id'],
                'username' => $req['username'],
                'real_name' => $req['real_name'],
                'avatar' => $req['avatar'],
                'created_at' => $req['created_at']
            ];
        }
        
        // 2. 资金待处理记录
        $pendingTransfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u1', 't.to_user_id = u1.id')
            ->leftJoin('users u2', 't.from_user_id = u2.id')
            ->where(function($query) use ($userId) {
                // 我发起的待确认转账
                $query->where('t.from_user_id', $userId)
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                // 我作为接收方的待确认转账
                $query->where('t.to_user_id', $userId)
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                // 我发起的删除请求
                $query->where('t.from_user_id', $userId)
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->whereOr(function($query) use ($userId) {
                // 我作为接收方的删除请求
                $query->where('t.to_user_id', $userId)
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->field('t.*, u1.real_name as to_name, u2.real_name as from_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->select()
            ->toArray();
        
        foreach ($pendingTransfers as $transfer) {
            if ($transfer['confirmed'] == 0) {
                // 待确认转账
                if ($transfer['from_user_id'] == $userId) {
                    // 我是发起人
                    $result[] = [
                        'type' => 'transfer_pending',
                        'id' => $transfer['id'],
                        'title' => '待确认转账',
                        'content' => '您发起的向 ' . ($transfer['to_name'] ?: '用户') . ' 的' . 
                                     ($transfer['transfer_type'] == 'in' ? '转入' : '转出') . 
                                     ' 金额 ¥' . number_format($transfer['amount'], 2) . ' 等待确认',
                        'transfer_id' => $transfer['id'],
                        'transfer_type' => $transfer['transfer_type'],
                        'amount' => $transfer['amount'],
                        'to_name' => $transfer['to_name'],
                        'from_name' => $transfer['from_name'],
                        'from_user_id' => $transfer['from_user_id'],
                        'created_at' => $transfer['created_at']
                    ];
                } else {
                    // 我是接收人
                    $result[] = [
                        'type' => 'transfer_pending',
                        'id' => $transfer['id'],
                        'title' => '待确认转账',
                        'content' => ($transfer['from_name'] ?: '用户') . ' 向您发起的' . 
                                     ($transfer['transfer_type'] == 'in' ? '转入' : '转出') . 
                                     ' 金额 ¥' . number_format($transfer['amount'], 2) . ' 等待确认',
                        'transfer_id' => $transfer['id'],
                        'transfer_type' => $transfer['transfer_type'],
                        'amount' => $transfer['amount'],
                        'to_name' => $transfer['to_name'],
                        'from_name' => $transfer['from_name'],
                        'from_user_id' => $transfer['from_user_id'],
                        'created_at' => $transfer['created_at']
                    ];
                }
            } elseif ($transfer['delete_requested'] == 1) {
                // 待确认删除
                if ($transfer['from_user_id'] == $userId) {
                    // 我是删除请求发起人
                    $result[] = [
                        'type' => 'delete_request',
                        'id' => $transfer['id'],
                        'title' => '待确认删除',
                        'content' => '您发起的删除转账记录申请等待确认',
                        'transfer_id' => $transfer['id'],
                        'delete_requester_id' => $transfer['from_user_id'],
                        'created_at' => $transfer['created_at']
                    ];
                } else {
                    // 我是接收人
                    $result[] = [
                        'type' => 'delete_request',
                        'id' => $transfer['id'],
                        'title' => '待确认删除',
                        'content' => ($transfer['from_name'] ?: '用户') . ' 发起的删除转账记录申请等待确认',
                        'transfer_id' => $transfer['id'],
                        'delete_requester_id' => $transfer['from_user_id'],
                        'created_at' => $transfer['created_at']
                    ];
                }
            }
        }
        
        // 3. 对外投资待处理记录
        // 3.1 待确认的投资人变更请求（我发起的或我作为投资人的）
        $pendingChangeRequests = Db::table('investor_change_requests')
            ->alias('r')
            ->leftJoin('users u1', 'r.manager_id = u1.id')
            ->leftJoin('users u2', 'r.investor_id = u2.id')
            ->where('r.status', 'pending')
            ->where(function($query) use ($userId) {
                // 我是投资人（接收方）或我是经理（发起人）
                $query->where('r.investor_id', $userId)
                      ->whereOr('r.manager_id', $userId);
            })
            ->field('r.*, u1.real_name as manager_name, u1.username as manager_username, u2.real_name as investor_name, u2.username as investor_username')
            ->order('r.created_at', 'desc')
            ->select()
            ->toArray();
        
        foreach ($pendingChangeRequests as $req) {
            $isInitiator = ($req['manager_id'] == $userId);
            if ($isInitiator) {
                // 我是经理（发起人）
                $changeContent = "您申请修改与【" . ($req['investor_name'] ?: $req['investor_username']) . "】的投资关系";
            } else {
                // 我是投资人（接收方）
                $changeContent = "【" . ($req['manager_name'] ?: $req['manager_username']) . "】申请修改投资关系";
            }
            
            if ($req['old_share_ratio'] != $req['new_share_ratio']) {
                $changeContent .= "，分成比例从 " . $req['old_share_ratio'] . "% 改为 " . $req['new_share_ratio'] . "%";
            }
            if ($req['old_start_date'] != $req['new_start_date']) {
                $changeContent .= "，开始日期从 " . $req['old_start_date'] . " 改为 " . $req['new_start_date'];
            }
            if (!empty($req['new_notes'])) {
                $changeContent .= "，备注: " . $req['new_notes'];
            }
            
            $result[] = [
                'type' => 'investor_change_request',
                'id' => $req['id'],
                'title' => '待确认变更请求',
                'content' => $changeContent,
                'change_request_id' => $req['id'],
                'manager_id' => $req['manager_id'],
                'manager_name' => $req['manager_name'],
                'manager_username' => $req['manager_username'],
                'investor_id' => $req['investor_id'],
                'investor_name' => $req['investor_name'],
                'investor_username' => $req['investor_username'],
                'is_initiator' => $isInitiator,
                'old_share_ratio' => $req['old_share_ratio'],
                'new_share_ratio' => $req['new_share_ratio'],
                'old_start_date' => $req['old_start_date'],
                'new_start_date' => $req['new_start_date'],
                'old_notes' => $req['old_notes'],
                'new_notes' => $req['new_notes'],
                'created_at' => $req['created_at']
            ];
        }
        
        return $this->jsonSuccess($result);
    }
    
    public function getInvestorDetail(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('id', 0));

        if ($managerId <= 0) {
            return $this->jsonError('无效的基金经理ID');
        }

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] userId={$userId} managerId={$managerId} START\n", FILE_APPEND);

        // 双向检测：支持资金管理(我是经理)和对外投资(我是投资人)两种场景
        $hasRelationAsManager = Db::table('transfers')
            ->where('from_user_id', $userId)
            ->where('to_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasRelationAsInvestor = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('from_user_id', $managerId)
            ->where('confirmed', 1)
            ->find();

        $hasProfitSharing = Db::table('profit_sharing')
            ->where(function($query) use ($userId, $managerId) {
                $query->where(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $userId)->where('investor_id', $managerId);
                })->whereOr(function($q) use ($userId, $managerId) {
                    $q->where('manager_id', $managerId)->where('investor_id', $userId);
                });
            })
            ->find();

        if (!$hasRelationAsManager && !$hasRelationAsInvestor && !$hasProfitSharing) {
            @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] 不存在投资关系! asManager=" . ($hasRelationAsManager ? 'Y' : 'N') . " asInvestor=" . ($hasRelationAsInvestor ? 'Y' : 'N') . " ps=" . ($hasProfitSharing ? 'Y' : 'N') . "\n", FILE_APPEND);
            return $this->jsonError('不存在投资关系');
        }

        // 根据实际关系确定角色
        $isManager = $hasRelationAsManager || ($hasProfitSharing && $hasProfitSharing['manager_id'] == $userId);

        if ($isManager) {
            $queryFrom = $userId;
            $queryTo = $managerId;
            $netValueUserId = $userId;
        } else {
            $queryFrom = $managerId;
            $queryTo = $userId;
            $netValueUserId = $managerId;
        }

        @file_put_contents(__DIR__ . '/../../runtime/api_debug.log', date('Y-m-d H:i:s') . " [getInvestorDetail] isManager=" . ($isManager ? 'Y' : 'N') . " from={$queryFrom} to={$queryTo}\n", FILE_APPEND);

        $manager = Db::table('users')
            ->where('id', $managerId)
            ->field('id as manager_id, id as investor_id, username, real_name')
            ->find();

        if (!$manager) {
            return $this->jsonError('基金经理不存在');
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $netValueUserId)
            ->where('investor_id', $isManager ? $managerId : $userId)
            ->where('status', 'active')
            ->find();

        $manager['share_ratio'] = $profitSharing ? $profitSharing['share_ratio'] : 50;
        $manager['start_date'] = $profitSharing ? $profitSharing['start_date'] : '-';

        $startDate = $manager['start_date'];

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $netValueUserId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        $amountIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $amountOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('amount');

        $sharesIn = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');

        $sharesOut = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->where('transfer_type', 'out')
            ->where('transfer_date', '>=', $startDate)
            ->sum('shares');
        
        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);
        
        $assetPage = max(1, intval($request->get('asset_page', 1)));
        $transferPage = max(1, intval($request->get('transfer_page', 1)));
        $pageSize = 20;
        
        $shareRatio = floatval($manager['share_ratio']) / 100;
        $allAssetRecords = $this->getInvestorAssetRecords($netValueUserId, $isManager ? $managerId : $userId, $manager['start_date'], $shares, $shareRatio, $principal);
        
        $assetTotal = count($allAssetRecords);
        $assetTotalPages = max(1, ceil($assetTotal / $pageSize));
        $assetPage = min($assetPage, $assetTotalPages);
        $assetOffset = ($assetPage - 1) * $pageSize;
        $assetRecords = array_slice($allAssetRecords, $assetOffset, $pageSize);
        
        $assetPagination = [
            'current_page' => $assetPage,
            'total_pages' => $assetTotalPages,
            'total' => $assetTotal,
            'has_prev' => $assetPage > 1,
            'has_next' => $assetPage < $assetTotalPages
        ];
        
        $latestPrincipal = 0;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $dailyProfit = null;
        $dailyRate = null;
        
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            if (count($allAssetRecords) > 1) {
                $previousRecord = $allAssetRecords[1];
                $dailyProfit = $latestRecord['total_asset'] - $previousRecord['total_asset'];
                $dailyRate = $previousRecord['total_asset'] > 0
                    ? round(($latestRecord['total_asset'] - $previousRecord['total_asset']) / $previousRecord['total_asset'] * 100, 2)
                    : 0;
            }
        }
        
        $transferTotal = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->count();

        $transferTotalPages = max(1, ceil($transferTotal / $pageSize));
        $transferPage = min($transferPage, $transferTotalPages);
        $transferOffset = ($transferPage - 1) * $pageSize;

        $transfers = Db::table('transfers')
            ->where('from_user_id', $queryFrom)
            ->where('to_user_id', $queryTo)
            ->where('confirmed', 1)
            ->order('transfer_date', 'desc')
            ->order('created_at', 'desc')
            ->limit($transferOffset, $pageSize)
            ->select()
            ->toArray();
        
        $transferPagination = [
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'total' => $transferTotal,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];
        
        return $this->jsonSuccess([
            'investor' => $manager,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'totalAsset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'dailyProfit' => $dailyProfit,
            'dailyRate' => $dailyRate,
            'currentNetValue' => $currentNetValue,
            'assetRecords' => $assetRecords,
            'assetPagination' => $assetPagination,
            'transfers' => $transfers,
            'transferPagination' => $transferPagination
        ]);
    }

    public function getHelpDocs()
    {
        $categoryId = intval($this->request->get('category_id', 0));

        try {
            Db::execute("CREATE TABLE IF NOT EXISTS `help_categories` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(50) NOT NULL DEFAULT '',
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            Db::execute("CREATE TABLE IF NOT EXISTS `help_docs` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `category_id` int(11) unsigned NOT NULL DEFAULT 0,
                `title` varchar(200) NOT NULL DEFAULT '',
                `content` text,
                `sort_order` int(11) NOT NULL DEFAULT 0,
                `status` tinyint(1) NOT NULL DEFAULT 1,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_category_id` (`category_id`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Exception $e) {}

        $categories = Db::table('help_categories')
            ->where('status', 1)
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $query = Db::table('help_docs')
            ->alias('d')
            ->leftJoin('help_categories c', 'd.category_id = c.id')
            ->field('d.id, d.category_id, d.title, d.content, d.created_at, c.name as category_name')
            ->where('d.status', 1)
            ->order('d.sort_order', 'asc')
            ->order('d.id', 'desc');

        if ($categoryId > 0) {
            $query->where('d.category_id', $categoryId);
        }

        $docs = $query->select()->toArray();

        return $this->jsonSuccess([
            'categories' => $categories,
            'docs' => $docs
        ]);
    }

    public function getDonateInfo()
    {
        $configs = Db::table('system_config')
            ->whereIn('config_key', ['donate_title', 'donate_content', 'donate_wechat_qr', 'donate_alipay_qr'])
            ->select()
            ->toArray();

        $settings = [];
        foreach ($configs as $c) {
            $settings[$c['config_key']] = $c['config_value'];
        }

        $baseUrl = $this->request->domain();

        $wechatQr = $settings['donate_wechat_qr'] ?? '';
        if (!empty($wechatQr)) {
            if (strpos($wechatQr, 'http') !== 0 && strpos($wechatQr, '//') !== 0) {
                $wechatQr = rtrim($baseUrl, '/') . '/' . ltrim($wechatQr, '/');
            }
        }

        $alipayQr = $settings['donate_alipay_qr'] ?? '';
        if (!empty($alipayQr)) {
            if (strpos($alipayQr, 'http') !== 0 && strpos($alipayQr, '//') !== 0) {
                $alipayQr = rtrim($baseUrl, '/') . '/' . ltrim($alipayQr, '/');
            }
        }

        return $this->jsonSuccess([
            'title' => $settings['donate_title'] ?? '支持作者',
            'content' => $settings['donate_content'] ?? '',
            'wechat_qr' => $wechatQr,
            'alipay_qr' => $alipayQr
        ]);
    }

    public function getStockData()
    {
        $keyword = $this->request->get('keyword', '');
        $market = $this->request->get('market', '');
        $page = intval($this->request->get('page', 1));
        $pageSize = min(intval($this->request->get('page_size', 30)), 100);

        Db::execute("CREATE TABLE IF NOT EXISTS `stock_data` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `stock_code` varchar(20) NOT NULL DEFAULT '' COMMENT '股票代码',
            `stock_name` varchar(50) NOT NULL DEFAULT '' COMMENT '股票名称',
            `open_price` decimal(10,3) DEFAULT 0,
            `close_price` decimal(10,3) DEFAULT 0,
            `high_price` decimal(10,3) DEFAULT 0,
            `low_price` decimal(10,3) DEFAULT 0,
            `pre_close` decimal(10,3) DEFAULT 0,
            `change_amount` decimal(10,3) DEFAULT 0,
            `change_percent` decimal(10,3) DEFAULT 0,
            `turnover_rate` decimal(10,3) DEFAULT 0,
            `volume` bigint(20) DEFAULT 0,
            `amount` decimal(18,2) DEFAULT 0,
            `market_cap` decimal(18,2) DEFAULT 0,
            `circulating_cap` decimal(18,2) DEFAULT 0,
            `pe_ratio` decimal(10,2) DEFAULT 0,
            `pb_ratio` decimal(10,2) DEFAULT 0,
            `industry` varchar(50) DEFAULT '',
            `market` varchar(20) DEFAULT '',
            `region` varchar(30) DEFAULT '',
            `trade_date` date DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_code_date` (`stock_code`,`trade_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $query = Db::table('stock_data');

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('stock_code', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            });
        }
        if (!empty($market)) {
            $query->where('market', $market);
        }

        $total = $query->count();
        $list = $query->order('change_percent', 'desc')
            ->page($page, $pageSize)
            ->select()
            ->toArray();

        return $this->jsonSuccess([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize
        ]);
    }

    public function getTradingNote()
    {
        $id = intval($this->request->get('id', 0));
        if ($id <= 0) {
            return $this->jsonError('无效ID');
        }

        $note = Db::table('trading_notes')->where('id', $id)->find();
        if (!$note) {
            return $this->jsonError('笔记不存在');
        }

        return $this->jsonSuccess($note);
    }

    private static function convertInternalToPublicUrl($url)
    {
        if (empty($url) || strpos($url, 'http') !== 0) {
            return $url;
        }
        if (strpos($url, '-internal.aliyuncs.com') !== false || strpos($url, '-internal.oss-cn-') !== false) {
            $url = str_replace('-internal.aliyuncs.com', '.aliyuncs.com', $url);
            $url = str_replace('-internal.oss-cn-', '.oss-cn-', $url);
        }
        return $url;
    }

    public function getManagerProducts(Request $request)
    {
        if (!$this->isLoggedIn()) {
            return $this->jsonError('请先登录', 401);
        }

        $userId = $this->getUserId();
        $managerId = intval($request->get('manager_id', 0));
        $transferType = $request->get('transfer_type', '');

        if ($managerId <= 0) {
            return $this->jsonError('请选择基金经理');
        }

        // 如果选择的是自己，默认返回"基金经理ID+A0"
        if ($managerId == $userId) {
            $defaultProduct = [
                'product_id' => $managerId . 'A0',
                'product_name' => $managerId . 'A0',
                'display_name' => $managerId . 'A0'
            ];
            return $this->jsonSuccess([$defaultProduct]);
        }

        // 获取该投资人在该基金经理下实际有买入记录的产品
        $investedProducts = Db::table('transfers')
            ->where('from_user_id', $managerId)
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('transfer_type', 'in')
            ->where('product_id', 'not null')
            ->where('product_id', '<>', '')
            ->group('product_id')
            ->column('product_id');

        // 获取基金经理的产品
        $allProducts = Db::table('products')
            ->where('status', 1)
            ->order('product_type', 'asc')
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();

        $userProductStatus = Db::table('user_products')
            ->where('user_id', $managerId)
            ->column('status', 'product_id');

        // 定义默认启用的产品
        $defaultEnabledProducts = ['AA', 'BB', 'A0'];

        $products = [];
        foreach ($allProducts as $p) {
            $p['display_name'] = $managerId . $p['name'];
            $p['product_name'] = $p['display_name'];
            $p['product_id'] = $p['display_name'];

            // 判断用户状态
            if (isset($userProductStatus[$p['id']])) {
                $p['user_status'] = $userProductStatus[$p['id']];
            } else {
                if (in_array($p['name'], $defaultEnabledProducts)) {
                    $p['user_status'] = 1;
                } else {
                    $p['user_status'] = 0;
                }
            }

            // 如果是买入类型，只返回启用的产品且不包含A0
            if ($transferType === 'in') {
                if ($p['user_status'] == 1 && $p['name'] != 'A0') {
                    $products[] = $p;
                }
            } else {
                // 赎回类型，只返回投资人实际有买入记录的产品
                if (in_array($p['display_name'], $investedProducts)) {
                    $products[] = $p;
                }
            }
        }

        return $this->jsonSuccess($products);
    }
}
