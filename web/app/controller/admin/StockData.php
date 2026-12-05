<?php

namespace app\controller\admin;

use app\BaseController;
use app\middleware\AdminAuth;
use think\facade\Db;
use think\facade\Session;
use think\facade\View;

class StockData extends BaseController
{
    protected $middleware = [AdminAuth::class];

    private function ensureTable()
    {
        Db::execute("CREATE TABLE IF NOT EXISTS `stock_data` (
            `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
            `stock_code` varchar(20) NOT NULL DEFAULT '' COMMENT '股票代码',
            `stock_name` varchar(50) NOT NULL DEFAULT '' COMMENT '股票名称',
            `open_price` decimal(10,3) DEFAULT 0 COMMENT '开盘价',
            `close_price` decimal(10,3) DEFAULT 0 COMMENT '收盘价',
            `high_price` decimal(10,3) DEFAULT 0 COMMENT '最高价',
            `low_price` decimal(10,3) DEFAULT 0 COMMENT '最低价',
            `pre_close` decimal(10,3) DEFAULT 0 COMMENT '昨收价',
            `change_amount` decimal(10,3) DEFAULT 0 COMMENT '涨跌额',
            `change_percent` decimal(10,3) DEFAULT 0 COMMENT '涨跌幅',
            `turnover_rate` decimal(10,3) DEFAULT 0 COMMENT '换手率',
            `volume` bigint(20) DEFAULT 0 COMMENT '成交量(手)',
            `amount` decimal(18,2) DEFAULT 0 COMMENT '成交额(元)',
            `market_cap` decimal(18,2) DEFAULT 0 COMMENT '总市值(元)',
            `circulating_cap` decimal(18,2) DEFAULT 0 COMMENT '流通市值(元)',
            `pe_ratio` decimal(10,2) DEFAULT 0 COMMENT '市盈率',
            `pb_ratio` decimal(10,2) DEFAULT 0 COMMENT '市净率',
            `industry` varchar(50) DEFAULT '' COMMENT '所属行业',
            `market` varchar(20) DEFAULT '' COMMENT '所属市场',
            `region` varchar(30) DEFAULT '' COMMENT '所属地区',
            `trade_date` date DEFAULT NULL COMMENT '交易日期',
            `updated_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_code_date` (`stock_code`,`trade_date`),
            KEY `idx_market` (`market`),
            KEY `idx_industry` (`industry`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='股票数据表'");
    }

    public function index()
    {
        $this->ensureTable();

        $pageTitle = '股票数据';
        $success = '';
        $error = '';

        $keyword = $this->request->get('keyword', '');
        $filterMarket = $this->request->get('market', '');
        $filterIndustry = $this->request->get('industry', '');

        $query = Db::table('stock_data');

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('stock_code', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            });
        }
        if (!empty($filterMarket)) {
            $query->where('market', $filterMarket);
        }
        if (!empty($filterIndustry)) {
            $query->where('industry', $filterIndustry);
        }

        $total = $query->count();
        $list = $query->order('change_percent', 'desc')
            ->paginate([
                'list_rows' => 50,
                'page' => $this->request->get('page', 1),
            ]);

        foreach ($list as &$item) {
            $item['amount_wan'] = !empty($item['amount']) && $item['amount'] > 0 ? round($item['amount'] / 10000, 2) : '-';
            $item['market_cap_yi'] = !empty($item['market_cap']) && $item['market_cap'] > 0 ? round($item['market_cap'] / 100000000, 2) : '-';
            $item['pe_ratio_display'] = !empty($item['pe_ratio']) && $item['pe_ratio'] > 0 ? $item['pe_ratio'] : '-';
        }
        unset($item);

        $markets = Db::table('stock_data')->group('market')->column('market');
        $industries = Db::table('stock_data')->group('industry')->column('industry');

        $lastSyncDate = Db::table('stock_data')->max('trade_date');
        $totalCount = Db::table('stock_data')->count();
        $syncTime = Db::table('stock_data')->max('updated_at');

        $currentUser = getCurrentUser();

        if (Session::has('success')) {
            $success = Session::pull('success');
        }

        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'list' => $list,
            'total' => $total,
            'keyword' => $keyword,
            'filterMarket' => $filterMarket,
            'filterIndustry' => $filterIndustry,
            'markets' => $markets,
            'industries' => $industries,
            'lastSyncDate' => $lastSyncDate,
            'totalCount' => $totalCount,
            'syncTime' => $syncTime,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);

        return View::fetch('stock_data/index');
    }

    public function sync()
    {
        $this->ensureTable();

        try {
            set_time_limit(300);

            $today = date('Y-m-d');
            $hour = (int)date('H');
            $minute = (int)date('i');

            $isTradingDay = true;
            $weekDay = (int)date('w');
            if ($weekDay === 0 || $weekDay === 6) {
                $isTradingDay = false;
            }

            $holidays = ['2026-01-01','2026-01-28','2026-01-29','2026-01-30','2026-01-31',
                         '2026-02-16','2026-02-17','2026-02-18','2026-02-19','2026-02-20',
                         '2026-04-04','2026-04-05','2026-04-06'];
            if (in_array($today, $holidays)) {
                $isTradingDay = false;
            }

            if (!$isTradingDay && $hour >= 15) {
                return redirect('/admin/stock-data?success=' . urlencode('今天非交易日，无需同步'));
            }

            Db::table('stock_data')->where('trade_date', '<>', $today)->delete();

            $allStocks = [];
            $pages = [1, 2];

            foreach ($pages as $page) {
                $url = "https://push2.eastmoney.com/api/qt/clist/get";
                $params = [
                    'pn' => $page,
                    'pz' => 5000,
                    'po' => 1,
                    'np' => 1,
                    'fltt' => 2,
                    'invt' => 2,
                    'fid' => 'f3',
                    'fs' => 'm:0+t:6,m:0+t:80,m:1+t:2,m:1+t:23,m:0+t:81+s:2048',
                    'fields' => 'f12,f14,f2,f3,f4,f5,f6,f7,f15,f16,f17,f18,f20,f21,f9,f10,f13'
                ];

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url . '?' . http_build_query($params));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 60);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode !== 200 || empty($response)) {
                    continue;
                }

                $data = json_decode($response, true);
                if (!isset($data['data']['diff']) || !is_array($data['data']['diff'])) {
                    continue;
                }

                foreach ($data['data']['diff'] as $item) {
                    $code = $item['f12'] ?? '';
                    $name = $item['f14'] ?? '';
                    if (empty($code)) continue;

                    $openPrice = isset($item['f17']) ? round($item['f17'] / 100, 3) : 0;
                    $preClose = isset($item['f18']) ? round($item['f18'] / 100, 3) : 0;
                    $closePrice = isset($item['f2']) ? round($item['f2'] / 100, 3) : 0;
                    $highPrice = isset($item['f15']) ? round($item['f15'] / 100, 3) : 0;
                    $lowPrice = isset($item['f16']) ? round($item['f16'] / 100, 3) : 0;
                    $changeAmount = isset($item['f4']) ? round($item['f4'] / 100, 3) : 0;
                    $changePercent = isset($item['f3']) ? round($item['f3'] / 100, 3) : 0;
                    $turnoverRate = isset($item['f8']) ? round($item['f8'], 3) : 0;
                    $volume = isset($item['f5']) ? intval($item['f5']) : 0;
                    $amount = isset($item['f6']) ? round($item['f6'], 2) : 0;
                    $marketCap = isset($item['f20']) ? round($item['f20'], 2) : 0;
                    $circulatingCap = isset($item['f21']) ? round($item['f21'], 2) : 0;
                    $peRatio = isset($item['f9']) ? round($item['f9'], 2) : 0;
                    $pbRatio = isset($item['f10']) ? round($item['f10'], 2) : 0;

                    $market = $this->detectMarket($code);
                    $region = $this->detectRegion($name);
                    $industry = '';

                    $allStocks[] = [
                        'stock_code' => $code,
                        'stock_name' => $name,
                        'open_price' => $openPrice,
                        'close_price' => $closePrice,
                        'high_price' => $highPrice,
                        'low_price' => $lowPrice,
                        'pre_close' => $preClose,
                        'change_amount' => $changeAmount,
                        'change_percent' => $changePercent,
                        'turnover_rate' => $turnoverRate,
                        'volume' => $volume,
                        'amount' => $amount,
                        'market_cap' => $marketCap,
                        'circulating_cap' => $circulatingCap,
                        'pe_ratio' => $peRatio,
                        'pb_ratio' => $pbRatio,
                        'industry' => $industry,
                        'market' => $market,
                        'region' => $region,
                        'trade_date' => $today,
                        'updated_at' => date('Y-m-d H:i:s')
                    ];
                }
            }

            if (empty($allStocks)) {
                return redirect('/admin/stock-data?error=' . urlencode('未获取到任何股票数据'));
            }

            $inserted = 0;
            foreach ($allStocks as $stock) {
                $exists = Db::table('stock_data')
                    ->where('stock_code', $stock['stock_code'])
                    ->where('trade_date', $today)
                    ->find();
                if ($exists) {
                    Db::table('stock_data')
                        ->where('id', $exists['id'])
                        ->update($stock);
                } else {
                    Db::table('stock_data')->insert($stock);
                }
                $inserted++;
            }

            logOperation('admin_sync_stock_data', 'admin', "同步股票数据: {$inserted}条");
            return redirect('/admin/stock-data?success=' . urlencode("同步成功！共 {$inserted} 条股票数据"));

        } catch (\Exception $e) {
            return redirect('/admin/stock-data?error=' . urlencode("同步失败: " . $e->getMessage()));
        }
    }

    private function detectMarket($code)
    {
        if (strpos($code, '688') === 0) return '科创板';
        if (strpos($code, '300') === 0 || strpos($code, '301') === 0) return '创业板';
        if (strpos($code, '8') === 0 || strpos($code, '4') === 0) return '北交所';
        if (strpos($code, '60') === 0 || strpos($code, '68') === 0) return '沪市';
        if (strpos($code, '00') === 0 || strpos($code, '30') === 0 || strpos($code, '159') === 0) return '深市';
        return '其他';
    }

    private function detectRegion($name)
    {
        $regions = [
            '北京' => ['北京','中科','航天','中航','中国中铁','中国建筑','中国石油','中国石化','工商银行','建设银行','农业银行','中国银行','交通银行','中国人寿','中国平安','新华保险','光大银行','民生银行','华夏银行','北京银行','首旅','全聚德','同仁堂'],
            '上海' => ['上海','浦发','上汽','上海电气','上海机场','上海医药','复星','光明','百联'],
            '深圳' => ['深圳','万科','招商','腾讯','比亚迪','中兴','迈瑞','立讯精密','顺丰','大族激光'],
            '广东' => ['广州','格力','美的','TCL','广汽','广发','珠江啤酒','海天味业'],
            '浙江' => ['杭州','宁波','温州','阿里巴巴','网易','吉利','万向','苏泊尔','公牛','三花智控','大华','海康威视'],
            '江苏' => ['南京','苏州','无锡','恒瑞','药明康德','洋河股份','亨通光电','长电科技'],
            '四川' => ['成都','五粮液','泸州老窖','通威','新希望','四川长虹','水井坊','舍得'],
            '贵州' => ['茅台','贵州茅台','老干妈'],
            '山东' => ['青岛啤酒','海尔','潍柴动力','烟台万华','晨鸣纸业','华鲁恒升'],
            '福建' => ['宁德时代','福耀玻璃','紫金矿业','安踏','特步','达利食品','片仔癀'],
            '安徽' => ['古井贡酒','海螺水泥','科大讯飞','阳光电源','国轩高科'],
            '湖南' => ['长沙','中联重科','爱尔眼科','蓝思科技','芒果超媒'],
            '湖北' => ['武汉','长江电力','东风汽车','烽火通信','华新水泥','九州通'],
            '河南' => ['郑州','双汇发展','牧原股份','宇通客车','洛阳钼业','中原证券'],
            '河北' => ['长城汽车','以岭药业','养元饮品','晶澳科技','天山发展'],
            '辽宁' => ['大连','鞍钢','沈阳机床','东软集团','辽宁成大'],
            '吉林' => ['长春','一汽轿车','吉林敖东','亚泰集团','欧亚集团'],
            '江西' => ['南昌','赣锋锂业','江铃汽车','洪都航空','江中药业'],
            '陕西' => ['西安','隆基绿能','西部证券','陕煤集团','西安饮食'],
            '重庆' => ['长安汽车','重庆啤酒','涪陵榨菜','智飞生物','西南证券'],
            '天津' => ['天津港','天士力','中海油服','红日药业','赛象科技'],
            '山西' => ['太原','汾酒','太钢不锈','山煤国际','美锦能源'],
            '内蒙古' => ['伊利股份','包钢稀土','北方稀土','鄂尔多斯','蒙牛乳业'],
            '新疆' => ['特变电工','中泰化学','新疆众和','金风科技','天润乳业'],
            '甘肃' => ['兰州','酒钢宏兴','莫高股份','敦煌种业','st皇台'],
            '广西' => ['柳州','柳工','桂林旅游','南宁糖业','南方黑芝麻'],
            '云南' => ['昆明','云南白药','锡业股份','驰宏锌锗','贝泰妮'],
            '海南' => ['海口','海南椰岛','罗牛山','普利制药','葫芦娃'],
            '西藏' => ['拉萨','西藏矿业','西藏天路','奇正藏药','梅花生物'],
            '青海' => ['西宁','盐湖股份','西宁特钢','藏格矿业','西部资源'],
            '宁夏' => ['银川','宁夏建材','新日恒力','中银绒业','西部创业'],
            '黑龙江' => ['哈尔滨','哈药集团','北大荒','秋林集团','st宜化'],
            '香港' => ['港股','腾讯','阿里','美团','小米','京东','网易','百度','快手'],
        ];
        foreach ($regions as $region => $keywords) {
            foreach ($keywords as $kw) {
                if (strpos($name, $kw) !== false) return $region;
            }
        }
        return '';
    }

    public function export()
    {
        $this->ensureTable();

        $keyword = $this->request->get('keyword', '');
        $filterMarket = $this->request->get('market', '');
        $filterIndustry = $this->request->get('industry', '');

        $query = Db::table('stock_data');

        if (!empty($keyword)) {
            $query->where(function($q) use ($keyword) {
                $q->whereLike('stock_code', "%{$keyword}%")
                  ->whereOr()->whereLike('stock_name', "%{$keyword}%");
            });
        }
        if (!empty($filterMarket)) {
            $query->where('market', $filterMarket);
        }
        if (!empty($filterIndustry)) {
            $query->where('industry', $filterIndustry);
        }

        $list = $query->order('change_percent', 'desc')->select()->toArray();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=stock_data_' . date('Ymd') . '.csv');
        echo "\xEF\xBB\xBF";
        echo "代码,名称,最新价,涨跌幅(%),涨跌额,开盘价,最高价,最低价,昨收价,换手率(%),成交量(手),成交额(元),总市值(亿),流通市值(亿),市盈率,市净率,行业,市场,地区,交易日期\n";

        foreach ($list as $row) {
            echo '"' . $row['stock_code'] . '",';
            echo '"' . $row['stock_name'] . '",';
            echo $row['close_price'] . ',';
            echo $row['change_percent'] . ',';
            echo $row['change_amount'] . ',';
            echo $row['open_price'] . ',';
            echo $row['high_price'] . ',';
            echo $row['low_price'] . ',';
            echo $row['pre_close'] . ',';
            echo $row['turnover_rate'] . ',';
            echo $row['volume'] . ',';
            echo $row['amount'] . ',';
            echo round($row['market_cap'] / 100000000, 2) . ',';
            echo round($row['circulating_cap'] / 100000000, 2) . ',';
            echo $row['pe_ratio'] . ',';
            echo $row['pb_ratio'] . ',';
            echo '"' . $row['industry'] . '",';
            echo '"' . $row['market'] . '",';
            echo '"' . $row['region'] . '",';
            echo $row['trade_date'] . "\n";
        }
        exit;
    }
}
