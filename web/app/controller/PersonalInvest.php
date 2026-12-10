<?php

namespace app\controller;

use app\BaseController;
use app\middleware\Auth;
use think\facade\Session;
use think\facade\View;
use think\facade\Db;

class PersonalInvest extends BaseController
{
    protected $middleware = [Auth::class];

    private function verifyTradePassword($user, string $password): array
    {
        return (new \app\service\MmTradePasswordService())->verify($user, $password);
    }

    private function isApiRequest()
    {
        $pathInfo = $this->request->pathinfo();
        return strpos($pathInfo, 'api/') === 0;
    }

    private function apiSuccess($message = '操作成功', $data = null)
    {
        return json(['code' => 200, 'message' => $message, 'data' => $data]);
    }

    private function apiError($message = '操作失败', $code = 400)
    {
        return json(['code' => $code, 'message' => $message, 'data' => null]);
    }

    /**
     * 判断是否是交易日
     * @param string $date 日期字符串 Y-m-d
     * @return bool
     */
    private function isTradingDay($date)
    {
        $time = strtotime($date);
        $weekDay = (int)date('w', $time);

        // 周末（周六、周日）不是交易日
        if ($weekDay === 0 || $weekDay === 6) {
            return false;
        }

        // 检查是否是法定节假日
        $holidays = ['2026-01-01', '2026-01-28', '2026-01-29', '2026-01-30', '2026-01-31',
                     '2026-02-16', '2026-02-17', '2026-02-18', '2026-02-19', '2026-02-20',
                     '2026-04-04', '2026-04-05', '2026-04-06'];
        if (in_array($date, $holidays)) {
            return false;
        }

        return true;
    }
    
    public function index()
    {
        $userId = Session::get('user_id');
        $pageTitle = '对外投资';
        
        $action = $this->request->post('action');
        $success = Session::pull('success', '');
        $error = Session::pull('error', '');

        if ($this->request->isGet() && $this->request->get('action') === 'get_available_managers') {
            $managers = $this->getAvailableManagers($userId);
            return json(['code' => 200, 'message' => 'success', 'data' => $managers]);
        }

        if ($this->request->isPost() && $action) {
            if ($action === 'add_transfer_request') {
                $transferType = $this->request->post('transfer_type', '');
                $managerId = intval($this->request->post('manager_id', 0));
                $amount = floatval($this->request->post('amount', 0));
                $transferDate = $this->request->post('transfer_date', date('Y-m-d'));
                $notes = $this->request->post('notes', '');
                $secondPassword = $this->request->post('second_password', '');
                $productId = $this->request->post('product_id', '');

                if (empty($transferType) || !in_array($transferType, ['in', 'out'])) {
                    $errorMsg = '请选择类型！';
                    if ($this->isApiRequest()) return $this->apiError($errorMsg);
                    $error = $errorMsg;
                } elseif ($managerId <= 0) {
                    $errorMsg = '请选择基金经理！';
                    if ($this->isApiRequest()) return $this->apiError($errorMsg);
                    $error = $errorMsg;
                } elseif (empty($productId)) {
                    $errorMsg = '请选择产品！';
                    if ($this->isApiRequest()) return $this->apiError($errorMsg);
                    $error = $errorMsg;
                } elseif ($amount <= 0) {
                    $errorMsg = '金额必须大于 0！';
                    if ($this->isApiRequest()) return $this->apiError($errorMsg);
                    $error = $errorMsg;
                } elseif (!$this->isTradingDay($transferDate)) {
                    $errorMsg = '非交易日不可申请添加记录！';
                    if ($this->isApiRequest()) return $this->apiError($errorMsg);
                    $error = $errorMsg;
                } else {
                    $user = Db::table('users')->where('id', $userId)->find();
                    $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                    if (!$verify['ok']) {
                        $errorMsg = (string) $verify['message'];
                        if ($this->isApiRequest()) return $this->apiError($errorMsg);
                        $error = $errorMsg;
                    } else {
                        $profitSharing = Db::table('profit_sharing')
                            ->where('manager_id', $managerId)
                            ->where('investor_id', $userId)
                            ->where('status', 'active')
                            ->find();

                        // 只有赎回时才需要检查是否有活跃投资关系
                        if ($transferType === 'out' && !$profitSharing) {
                            $errorMsg = '您与该基金经理不存在活跃的投资关系！';
                            if ($this->isApiRequest()) return $this->apiError($errorMsg);
                            $error = $errorMsg;
                        } else {
                            $netValueOnDate = Db::table('net_values')
                                ->where('user_id', $managerId)
                                ->where('value_date', '<=', $transferDate)
                                ->order('value_date', 'desc')
                                ->find();

                            $pricePerShare = ($netValueOnDate && floatval($netValueOnDate['net_value']) > 0)
                                ? floatval($netValueOnDate['net_value']) : 1;
                            $shares = $amount / $pricePerShare;

                            $prevShares = Db::table('net_values')
                                ->where('user_id', $managerId)
                                ->order('value_date', 'desc')
                                ->find();
                            $remainingShares = ($prevShares ? floatval($prevShares['total_shares']) : 0) +
                                ($transferType === 'in' ? $shares : -$shares);

                            // 获取产品信息 - 从product_id中提取产品名称（如1004AB中提取AB）
                            $productName = preg_replace('/^\d+/', '', $productId); // 去掉开头的数字
                            $product = Db::table('products')->where('name', $productName)->find();
                            $productType = $product ? $product['product_type'] : 'A';
                            
                            $isSelf = ($managerId == $userId);

                            $insertData = [
                                'from_user_id' => $managerId,  // 基金经理ID
                                'to_user_id' => $userId,      // 投资人ID（当前用户，发起人）
                                'amount' => $amount,
                                'transfer_type' => $transferType,
                                'transfer_date' => $transferDate,
                                'price_per_share' => $pricePerShare,
                                'shares' => $shares,
                                'remaining_shares' => $remainingShares,
                                'notes' => $notes,
                                'product_id' => $managerId . $productName,  // 基金经理ID+产品名称
                                'product_type' => $productType,
                                'confirmed' => $isSelf ? 1 : 0,
                                'confirmed_at' => $isSelf ? date('Y-m-d H:i:s') : null,
                                'created_at' => date('Y-m-d H:i:s')
                            ];

                            Db::table('transfers')->insert($insertData);

                            $managerUser = Db::table('users')->where('id', $managerId)->find();
                            $managerName = $managerUser ? ($managerUser['real_name'] ?: $managerUser['username']) : "ID:{$managerId}";
                            $transferTypeText = $transferType === 'in' ? '买入' : '赎回';

                            // 处理profit_sharing关系（买入时）
                            if ($transferType === 'in') {
                                $existingRelation = Db::table('profit_sharing')
                                    ->where('manager_id', $managerId)
                                    ->where('investor_id', $userId)
                                    ->find();
                                
                                if ($existingRelation) {
                                    if ($existingRelation['status'] !== 'active') {
                                        Db::table('profit_sharing')
                                            ->where('id', $existingRelation['id'])
                                            ->update([
                                                'status' => 'active',
                                                'start_date' => $transferDate,
                                                'updated_at' => date('Y-m-d H:i:s')
                                            ]);
                                    }
                                } else {
                                    Db::table('profit_sharing')->insert([
                                        'manager_id' => $managerId,
                                        'investor_id' => $userId,
                                        'start_date' => $transferDate,
                                        'status' => 'active',
                                        'created_at' => date('Y-m-d H:i:s'),
                                        'updated_at' => date('Y-m-d H:i:s')
                                    ]);
                                }
                            }

                            if ($isSelf) {
                                // 本人操作需要生成净值
                                \app\service\NetValueService::generateForUser($managerId);
                            }

                            if (!$isSelf) {
                                \app\service\NotificationService::notifyTransferPending(
                                    $managerId,  // 基金经理ID（from_user_id）
                                    $user['real_name'] ?: $user['username'],
                                    $amount,
                                    $transferType,
                                    $productId
                                );
                                logOperation('add_transfer_request', 'transfers', "申请{$transferTypeText}资金 ¥{$amount}，基金经理：{$managerName}，产品：{$productId}");
                                if ($this->isApiRequest()) return $this->apiSuccess('资金记录申请已提交，等待基金经理确认！');
                                $success = '资金记录申请已提交，等待基金经理确认！';
                                return redirect('/personal-invest')->with(['success' => $success]);
                            } else {
                                logOperation('add_transfer_self', 'transfers', "本人操作{$transferTypeText}资金 ¥{$amount}");
                                if ($this->isApiRequest()) return $this->apiSuccess('资金记录添加成功！');
                                $success = '资金记录添加成功！';
                                return redirect('/personal-invest')->with(['success' => $success]);
                            }
                        }
                    }
                }
            } elseif ($action === 'add_personal_invest') {
                $investDate = $this->request->post('invest_date', date('Y-m-d'));
                $amount = floatval($this->request->post('amount', 0));
                $investType = $this->request->post('invest_type', 'deposit');
                $notes = $this->request->post('notes', '');
                
                if ($amount > 0) {
                    Db::table('personal_invest')->insert([
                        'user_id' => $userId,
                        'invest_date' => $investDate,
                        'amount' => $amount,
                        'invest_type' => $investType,
                        'notes' => $notes,
                        'created_at' => date('Y-m-d H:i:s')
                    ]);
                    
                    logOperation('add_personal_invest', 'personal_invest', "添加个人投资记录：{$investType} {$amount}");
                    $success = '投资记录添加成功！';
                    return redirect('/personal-invest')->with(['success' => $success]);
                } else {
                    $error = '金额必须大于 0！';
                }
            } elseif ($action === 'delete_personal_invest') {
                $recordId = intval($this->request->post('record_id', 0));
                
                if ($recordId > 0) {
                    Db::table('personal_invest')
                        ->where('id', $recordId)
                        ->where('user_id', $userId)
                        ->delete();
                    logOperation('delete_personal_invest', 'personal_invest', "删除投资记录 ID: {$recordId}");
                    $success = '投资记录删除成功！';
                    return redirect('/personal-invest')->with(['success' => $success]);
                }
            } elseif ($action === 'cancel_delete_request') {
                $transferId = intval($this->request->post('transfer_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                
                if ($transferId <= 0) {
                    $error = '无效的转账记录！';
                } else {
                    $transfer = Db::table('transfers')->where('id', $transferId)->find();
                    
                    if (!$transfer) {
                        $error = '转账记录不存在！';
                    } elseif ($transfer['delete_requester_id'] != $userId) {
                        $error = '您没有权限撤销此删除申请！';
                    } elseif ($transfer['delete_requested'] != 1) {
                        $error = '该记录没有删除申请！';
                    } else {
                        $user = Db::table('users')->where('id', $userId)->find();
                        $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                        if (!$verify['ok']) {
                            $error = (string) $verify['message'];
                        } else {
                            Db::table('transfers')
                                ->where('id', $transferId)
                                ->update([
                                    'delete_requested' => 0,
                                    'delete_requested_at' => null,
                                    'delete_requester_id' => null
                                ]);
                            
                            logOperation('cancel_delete_request', 'transfers', "撤销删除申请 ID: {$transferId}");
                            $success = '已撤销删除申请！';
                            return redirect('/personal-invest')->with(['success' => $success]);
                        }
                    }
                }
            } elseif ($action === 'cancel_transfer_request') {
                $transferId = intval($this->request->post('transfer_id', 0));
                $secondPassword = $this->request->post('second_password', '');

                if ($transferId <= 0) {
                    $error = '无效的转账记录！';
                } else {
                    $transfer = Db::table('transfers')->where('id', $transferId)->find();

                    if (!$transfer) {
                        $error = '转账记录不存在！';
                    } elseif ($transfer['to_user_id'] != $userId) {  // to_user_id是投资人
                        $error = '您没有权限撤销此申请！';
                    } elseif ($transfer['confirmed'] == 1) {
                        $error = '该记录已确认，无法撤销！';
                    } else {
                        $user = Db::table('users')->where('id', $userId)->find();
                        $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                        if (!$verify['ok']) {
                            $error = (string) $verify['message'];
                        } else {
                            Db::table('transfers')->where('id', $transferId)->delete();
                            logOperation('cancel_transfer_request', 'transfers', "撤销投资申请 ID: {$transferId}");
                            $success = '已撤销申请！';
                            return redirect('/personal-invest')->with(['success' => $success]);
                        }
                    }
                }
            } elseif ($action === 'delete_transfer') {
                $transferId = intval($this->request->post('transfer_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                
                if ($transferId <= 0) {
                    $error = '无效的转账记录！';
                } else {
                    $transfer = Db::table('transfers')->where('id', $transferId)->find();
                    
                    if (!$transfer) {
                        $error = '转账记录不存在！';
                    } elseif ($transfer['from_user_id'] != $userId && $transfer['to_user_id'] != $userId) {
                        $error = '您没有权限删除此记录！';
                    } else {
                        $user = Db::table('users')->where('id', $userId)->find();
                        $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                        if (!$verify['ok']) {
                            $error = (string) $verify['message'];
                        } else {
                            $isSelf = ($transfer['from_user_id'] == $userId && $transfer['to_user_id'] == $userId);
                            
                            if ($isSelf) {
                                Db::table('transfers')->where('id', $transferId)->delete();
                                \app\service\NetValueService::generateForUser($userId);
                                logOperation('delete_transfer', 'transfers', "删除转账 ID: {$transferId}");
                                $success = '已删除转账记录！';
                                return redirect('/personal-invest')->with(['success' => $success]);
                            } else {
                                Db::table('transfers')
                                    ->where('id', $transferId)
                                    ->update([
                                        'delete_requested' => 1,
                                        'delete_requested_at' => date('Y-m-d H:i:s'),
                                        'delete_requester_id' => $userId
                                    ]);
                                
                                $notifyUserId = ($transfer['from_user_id'] == $userId) ? $transfer['to_user_id'] : $transfer['from_user_id'];
                                $isInvestor = ($transfer['to_user_id'] == $userId);
                                \app\service\NotificationService::notifyDeleteRequest(
                                    $notifyUserId,
                                    $user['real_name'] ?: $user['username'],
                                    $transfer['amount'],
                                    $isInvestor
                                );
                                
                                logOperation('request_delete_transfer', 'transfers', "申请删除转账 ID: {$transferId}");
                                $success = '已提交删除申请，等待对方确认！';
                                return redirect('/personal-invest')->with(['success' => $success]);
                            }
                        }
                    }
                }
            } elseif ($action === 'confirm_delete_transfer') {
                $transferId = intval($this->request->post('transfer_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                
                if ($transferId <= 0) {
                    $error = '无效的转账记录！';
                } else {
                    $transfer = Db::table('transfers')->where('id', $transferId)->find();
                    
                    if (!$transfer) {
                        $error = '转账记录不存在！';
                    } elseif ($transfer['from_user_id'] != $userId && $transfer['to_user_id'] != $userId) {
                        $error = '您没有权限确认此删除请求！';
                    } elseif ($transfer['delete_requested'] != 1) {
                        $error = '该记录没有删除请求！';
                    } else {
                        $user = Db::table('users')->where('id', $userId)->find();
                        $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                        if (!$verify['ok']) {
                            $error = (string) $verify['message'];
                        } else {
                            Db::table('transfers')->where('id', $transferId)->delete();
                            \app\service\NetValueService::generateForUser($transfer['from_user_id']);
                            
                            $notifyUserId = ($transfer['from_user_id'] == $userId) ? $transfer['to_user_id'] : $transfer['from_user_id'];
                            $isInvestor = ($transfer['to_user_id'] == $userId);
                            \app\service\NotificationService::notifyDeleteConfirmed(
                                $notifyUserId,
                                $user['real_name'] ?: $user['username'],
                                $transfer['amount'],
                                $isInvestor
                            );
                            
                            logOperation('confirm_delete_transfer', 'transfers', "确认删除转账 ID: {$transferId}");
                            $success = '已确认删除转账记录！';
                            return redirect('/personal-invest')->with(['success' => $success]);
                        }
                    }
                }
            } elseif ($action === 'confirm_investor_change') {
                $requestId = intval($this->request->post('request_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                
                if ($requestId <= 0) {
                    $error = '无效的请求ID！';
                } else {
                    $user = Db::table('users')->where('id', $userId)->find();
                    $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                    if (!$verify['ok']) {
                        $error = (string) $verify['message'];
                    } else {
                        $changeRequest = Db::table('investor_change_requests')
                            ->where('id', $requestId)
                            ->where('investor_id', $userId)
                            ->where('status', 'pending')
                            ->find();
                        
                        if (!$changeRequest) {
                            $error = '未找到待确认的修改请求！';
                        } else {
                            Db::table('profit_sharing')
                                ->where('id', $changeRequest['investor_rel_id'])
                                ->update([
                                    'start_date' => $changeRequest['new_start_date'],
                                    'notes' => $changeRequest['new_notes'],
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                            
                            Db::table('investor_change_requests')
                                ->where('id', $requestId)
                                ->update([
                                    'status' => 'confirmed',
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                            
                            \app\service\NotificationService::notifyInvestorChangeConfirmed(
                                $changeRequest['manager_id'],
                                $user['real_name'] ?? $user['username']
                            );
                            
                            logOperation('confirm_investor_change', 'personal_invest', "确认修改投资人请求 ID: {$requestId}");
                            $success = '修改请求已确认！';
                            return redirect('/personal-invest')->with(['success' => $success]);
                        }
                    }
                }
            } elseif ($action === 'reject_investor_change') {
                $requestId = intval($this->request->post('request_id', 0));
                $secondPassword = $this->request->post('second_password', '');
                
                if ($requestId <= 0) {
                    $error = '无效的请求ID！';
                } else {
                    $user = Db::table('users')->where('id', $userId)->find();
                    $verify = $user ? $this->verifyTradePassword($user, (string) $secondPassword) : ['ok' => false, 'message' => '用户不存在！'];
                    if (!$verify['ok']) {
                        $error = (string) $verify['message'];
                    } else {
                        $changeRequest = Db::table('investor_change_requests')
                            ->where('id', $requestId)
                            ->where('investor_id', $userId)
                            ->where('status', 'pending')
                            ->find();
                        
                        if (!$changeRequest) {
                            $error = '未找到待确认的修改请求！';
                        } else {
                            Db::table('investor_change_requests')
                                ->where('id', $requestId)
                                ->update([
                                    'status' => 'rejected',
                                    'updated_at' => date('Y-m-d H:i:s')
                                ]);
                            
                            \app\service\NotificationService::notifyInvestorChangeRejected(
                                $changeRequest['manager_id'],
                                $user['real_name'] ?? $user['username']
                            );
                            
                            logOperation('reject_investor_change', 'personal_invest', "拒绝修改投资人请求 ID: {$requestId}");
                            $success = '修改请求已拒绝！';
                            return redirect('/personal-invest')->with(['success' => $success]);
                        }
                    }
                }
            }
        }
        
        // 个人投资记录分页（保持原有逻辑）
        $page = max(1, intval($this->request->get('page', 1)));
        $pageSize = 20;
        $totalCount = Db::table('personal_invest')->where('user_id', $userId)->count();
        $totalPages = ceil($totalCount / $pageSize);
        $offset = ($page - 1) * $pageSize;
        
        $investRecords = Db::table('personal_invest')
            ->where('user_id', $userId)
            ->order('invest_date', 'desc')
            ->limit($offset, $pageSize)
            ->select()
            ->toArray();
        
        // 对外投资资金流水记录的筛选参数
        $filterDate = $this->request->get('filter_date', '');
        $filterProduct = $this->request->get('filter_product', '');
        $filterManager = $this->request->get('filter_manager', '');
        $filterType = $this->request->get('filter_type', '');
        
        $stats = Db::table('personal_invest')
            ->where('user_id', $userId)
            ->field('
                SUM(CASE WHEN invest_type = "deposit" THEN amount ELSE 0 END) as total_deposit,
                SUM(CASE WHEN invest_type = "withdraw" THEN amount ELSE 0 END) as total_withdraw
            ')
            ->find();
        
        $pagination = [
            'total' => $totalCount,
            'page_size' => $pageSize,
            'current_page' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages
        ];
        
        $currentUser = getCurrentUser();
        
        // 我的基金经理列表（只显示真正的对外投资关系）
        $myManagerIds = Db::table('transfers')
            ->alias('t')
            ->join('profit_sharing ps', 't.from_user_id = ps.manager_id AND t.to_user_id = ps.investor_id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('ps.status', 'active')
            ->group('t.from_user_id')
            ->column('t.from_user_id');
        
        $myManager = [];
        if (!empty($myManagerIds)) {
            $myManager = Db::table('users')
                ->whereIn('id', $myManagerIds)
                ->field('id as manager_id, username, real_name, phone, email')
                ->select()
                ->toArray();
            
            foreach ($myManager as &$manager) {
                $firstTransfer = Db::table('transfers')
                    ->where('to_user_id', $userId)
                    ->where('from_user_id', $manager['manager_id'])
                    ->where('confirmed', 1)
                    ->order('transfer_date', 'asc')
                    ->find();
                $manager['start_date'] = $firstTransfer ? $firstTransfer['transfer_date'] : '-';
                $manager['share_ratio'] = ($manager['manager_id'] == $userId) ? 100 : 50;
                $manager['status'] = 'active';
                
                // 获取该基金经理下所有产品的总本金和总份额
                $profitSharing = Db::table('profit_sharing')
                    ->where('manager_id', $manager['manager_id'])
                    ->where('investor_id', $userId)
                    ->where('status', 'active')
                    ->order('start_date', 'desc')
                    ->find();
                
                if ($profitSharing) {
                    $startDate = $profitSharing['start_date'];
                    
                    // 计算该基金经理下所有产品的总本金
                    $amountIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $manager['manager_id'])
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $amountOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $manager['manager_id'])
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('amount');
                    
                    $sharesIn = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $manager['manager_id'])
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'in')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $sharesOut = Db::table('transfers')
                        ->where('to_user_id', $userId)
                        ->where('from_user_id', $manager['manager_id'])
                        ->where('confirmed', 1)
                        ->where('transfer_type', 'out')
                        ->where('transfer_date', '>=', $startDate)
                        ->sum('shares');
                    
                    $manager['principal'] = floatval($amountIn) - floatval($amountOut);
                    $manager['shares'] = floatval($sharesIn) - floatval($sharesOut);
                } else {
                    $manager['principal'] = 0;
                    $manager['shares'] = 0;
                }
            }
            unset($manager);
        }
        
        // 构建对外投资资金流水记录查询
        $transferQuery = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1);
        
        // 应用筛选条件
        if ($filterDate) {
            $transferQuery->where('t.transfer_date', $filterDate);
        }
        if ($filterProduct) {
            $transferQuery->where('t.product_id', $filterProduct);
        }
        if ($filterManager) {
            $transferQuery->where('t.from_user_id', $filterManager);
        }
        if ($filterType) {
            $transferQuery->where('t.transfer_type', $filterType);
        }
        
        $transferTotalCount = (clone $transferQuery)->count();
        $transferPage = max(1, intval($this->request->get('transfer_page', 1)));
        $transferPageSize = 20;
        $transferTotalPages = ceil($transferTotalCount / $transferPageSize);
        $transferOffset = ($transferPage - 1) * $transferPageSize;
        
        $confirmedTransfers = (clone $transferQuery)
            ->field('t.*, u.real_name as from_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit($transferOffset, $transferPageSize)
            ->select()
            ->toArray();
        
        // 构建对外投资资金流水记录的分页额外参数
        $transferExtraParams = '';
        if ($filterDate) {
            $transferExtraParams .= '&filter_date=' . urlencode($filterDate);
        }
        if ($filterProduct) {
            $transferExtraParams .= '&filter_product=' . urlencode($filterProduct);
        }
        if ($filterManager) {
            $transferExtraParams .= '&filter_manager=' . urlencode($filterManager);
        }
        if ($filterType) {
            $transferExtraParams .= '&filter_type=' . urlencode($filterType);
        }
        
        $transferPagination = [
            'total' => $transferTotalCount,
            'page_size' => $transferPageSize,
            'current_page' => $transferPage,
            'total_pages' => $transferTotalPages,
            'has_prev' => $transferPage > 1,
            'has_next' => $transferPage < $transferTotalPages
        ];
        
        // 获取所有可选的筛选选项
        $allTransferProducts = Db::table('transfers')
            ->where('to_user_id', $userId)
            ->where('confirmed', 1)
            ->where('product_id', 'not null')
            ->where('product_id', '<>', '')
            ->field('product_id')
            ->distinct(true)
            ->order('product_id', 'asc')
            ->select()
            ->toArray();
        
        $allManagers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->field('t.from_user_id as id, u.real_name, u.username')
            ->distinct(true)
            ->order('u.real_name', 'asc')
            ->select()
            ->toArray();

        // 计算"对外投资资金流水记录"的交易份额、剩余份额和单价
        $confirmedTransfersCalc = $this->calculateConfirmedTransfersShares($userId, $confirmedTransfers);

        // 按基金经理+产品名称分组统计投资记录
        $transfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u', 't.from_user_id = u.id')
            ->where('t.to_user_id', $userId)
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '')
            ->field('t.from_user_id as manager_id, t.product_id, u.username, u.real_name')
            ->group('t.from_user_id, t.product_id')
            ->order('t.transfer_date', 'desc')
            ->select()
            ->toArray();

        $investRecords = [];
        $totalAsset = 0;
        $totalPrincipal = 0;
        $totalProfit = 0;
        $totalDailyProfit = 0;
        
        foreach ($transfers as $transfer) {
            $managerId = $transfer['manager_id'];
            $productId = $transfer['product_id'];
            $manager = Db::table('users')->where('id', $managerId)->field('id, username, real_name')->find();
            
            if (!$manager) {
                continue;
            }
            
            // 获取该基金经理的最新净值
            $latestNetValue = Db::table('net_values')
                ->where('user_id', $managerId)
                ->order('value_date', 'desc')
                ->find();
            $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;
            
            // 获取分成比例和开始日期
            $profitSharing = Db::table('profit_sharing')
                ->where('manager_id', $managerId)
                ->where('investor_id', $userId)
                ->where('status', 'active')
                ->order('start_date', 'desc')
                ->find();
            
            if (!$profitSharing) {
                continue;
            }
            
            $startDate = $profitSharing['start_date'];
            // 从产品中获取分红/手续费比例
            $shareRatio = 0.5; // 默认50%
            if ($productId) {
                $productName = preg_replace('/^\d+/', '', $productId);
                $product = Db::table('products')->where('name', $productName)->find();
                if ($product && $product['product_type'] === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
            
            // 计算该基金经理该产品的统计数据
            $amountIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $sharesIn = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $sharesOut = Db::table('transfers')
                ->where('to_user_id', $userId)
                ->where('from_user_id', $managerId)
                ->where('product_id', $productId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('shares');

            $principal = floatval($amountIn) - floatval($amountOut);
            $shares = floatval($sharesIn) - floatval($sharesOut);
            
            // 从资产记录列表获取最新日期的数据
            $assetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal, $productId);
            
            $dailyProfit = 0;
            
            if (!empty($assetRecords)) {
                $latestAsset = $assetRecords[0];
                
                // 计算日盈亏 - 和详情页保持一致
                $dailyProfit = 0;
                if (count($assetRecords) > 1) {
                    $previousAsset = $assetRecords[1];
                    $dailyProfit = $latestAsset['total_asset'] - $previousAsset['total_asset'];
                }
                
                $investRecords[] = [
                    'manager_id' => $managerId,
                    'product_id' => $productId,
                    'real_name' => $manager['real_name'],
                    'username' => $manager['username'],
                    'principal' => $latestAsset['principal'],
                    'shares' => $latestAsset['shares'],
                    'total_asset' => $latestAsset['total_asset'],
                    'profit' => $latestAsset['total_asset'] - $latestAsset['principal']
                ];
                
                $totalAsset += $latestAsset['total_asset'];
                $totalPrincipal += $latestAsset['principal'];
                $totalProfit += $latestAsset['total_asset'] - $latestAsset['principal'];
                $totalDailyProfit += $dailyProfit;
            }
        }

        // 排序：本账号在最前面，然后按基金经理ID，再按产品名称
        usort($investRecords, function($a, $b) use ($userId) {
            // 1. 本账号排在最前面
            $aIsSelf = ($a['manager_id'] == $userId);
            $bIsSelf = ($b['manager_id'] == $userId);
            
            if ($aIsSelf && !$bIsSelf) {
                return -1;
            }
            if (!$aIsSelf && $bIsSelf) {
                return 1;
            }
            
            // 2. 按基金经理ID排序
            if ($a['manager_id'] != $b['manager_id']) {
                return $a['manager_id'] - $b['manager_id'];
            }
            
            // 3. 按产品名称排序
            return strcmp($a['product_id'], $b['product_id']);
        });
        
        $pendingTransfers = Db::table('transfers')
            ->alias('t')
            ->leftJoin('users u1', 't.from_user_id = u1.id')
            ->leftJoin('users u2', 't.to_user_id = u2.id')
            ->where(function($query) use ($userId) {
                $query->where('t.to_user_id', $userId)  // to_user_id是投资人
                      ->where('t.confirmed', 0);
            })
            ->whereOr(function($query) use ($userId) {
                $query->where('t.to_user_id', $userId)  // to_user_id是投资人
                      ->where('t.delete_requested', 1)
                      ->where('t.confirmed', 1);
            })
            ->field('t.*, u1.real_name as from_name, u2.real_name as to_name')
            ->order('t.transfer_date', 'desc')
            ->order('t.id', 'desc')
            ->limit(20)
            ->select()
            ->toArray();
        
        // 获取投资人待确认的修改请求
        $pendingChangeRequests = Db::table('investor_change_requests')
            ->alias('r')
            ->leftJoin('users u', 'r.manager_id = u.id')
            ->where('r.investor_id', $userId)
            ->where('r.status', 'pending')
            ->field('r.*, u.real_name as manager_name, u.username as manager_username')
            ->order('r.created_at', 'desc')
            ->select()
            ->toArray();
        
        // 获取产品列表
        $products = Db::table('products')
            ->order('sort_order', 'asc')
            ->order('id', 'asc')
            ->select()
            ->toArray();
        
        View::assign([
            'pageTitle' => $pageTitle,
            'currentUser' => $currentUser,
            'investRecords' => $investRecords,
            'stats' => $stats,
            'totalAsset' => $totalAsset,
            'totalPrincipal' => $totalPrincipal,
            'totalProfit' => $totalProfit,
            'totalDailyProfit' => $totalDailyProfit,
            'pagination' => $pagination,
            'success' => $success,
            'error' => $error,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token'),
            'myManager' => $myManager,
            'confirmedTransfers' => $confirmedTransfers,
            'confirmedTransfersCalc' => $confirmedTransfersCalc,
            'pendingTransfers' => $pendingTransfers,
            'pendingChangeRequests' => $pendingChangeRequests,
            'friends' => $this->getFriendsList($userId),
            'managerInvestorRecords' => $this->getManagerInvestorRecords($userId),
            'availableManagers' => $this->getAvailableManagers($userId),
            'products' => $products,
            // 对外投资资金流水记录筛选参数
            'transferPagination' => $transferPagination,
            'transferExtraParams' => $transferExtraParams,
            'filterDate' => $filterDate,
            'filterProduct' => $filterProduct,
            'filterManager' => $filterManager,
            'filterType' => $filterType,
            // 对外投资资金流水记录筛选选项
            'allTransferProducts' => $allTransferProducts,
            'allManagers' => $allManagers
        ]);
        
        return View::fetch('personal_invest/index');
    }

    /**
     * 基金经理详情
     */
    public function detail()
    {
        $userId = Session::get('user_id');
        $managerId = intval($this->request->get('id', 0));
        $productId = $this->request->get('product_id', '');

        if ($managerId <= 0) {
            return redirect('/personal-invest');
        }

        // 验证是否存在投资关系
        $hasRelation = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->find();

        if (!$hasRelation) {
            return redirect('/personal-invest');
        }

        // 获取基金经理信息
        $manager = Db::table('users')
            ->where('id', $managerId)
            ->field('id as manager_id, username, real_name')
            ->find();

        if (!$manager) {
            return redirect('/personal-invest');
        }

        // 获取分成比例和开始日期
        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $userId)
            ->where('status', 'active')
            ->find();

        // 从产品中获取分红/手续费比例
        $productType = 'A'; // 默认类型A
        $shareRatio = 0.5; // 默认50%
        if ($productId) {
            $productName = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productName)->find();
            if ($product) {
                $productType = $product['product_type'];
                if ($productType === 'A') {
                    $shareRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
        }
        
        // 从资金记录中获取最早的日期作为开始日期
        $earliestTransferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $earliestTransferQuery->where('product_id', $productId);
        }
        
        $earliestTransfer = $earliestTransferQuery
            ->order('transfer_date', 'asc')
            ->find();
        
        $manager['start_date'] = $earliestTransfer ? $earliestTransfer['transfer_date'] : ($profitSharing ? $profitSharing['start_date'] : '-');
        $startDate = $manager['start_date'];

        // 获取当前净值
        $latestNetValue = Db::table('net_values')
            ->where('user_id', $managerId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        // 计算统计数据（从开始日期起）
        $amountInQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');

        $amountOutQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');

        $sharesInQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'in');

        $sharesOutQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_type', 'out');
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $amountInQuery->where('product_id', $productId);
            $amountOutQuery->where('product_id', $productId);
            $sharesInQuery->where('product_id', $productId);
            $sharesOutQuery->where('product_id', $productId);
        }
        
        $amountIn = $amountInQuery->sum('amount');
        $amountOut = $amountOutQuery->sum('amount');
        $sharesIn = $sharesInQuery->sum('shares');
        $sharesOut = $sharesOutQuery->sum('shares');

        $principal = floatval($amountIn) - floatval($amountOut);
        $shares = floatval($sharesIn) - floatval($sharesOut);

        // 获取分页参数
        $assetPage = max(1, intval($this->request->get('asset_page', 1)));
        $transferPage = max(1, intval($this->request->get('transfer_page', 1)));
        $pageSize = 20;

        // 获取资产记录
        $allAssetRecords = $this->getInvestorAssetRecords($managerId, $userId, $startDate, $shares, $shareRatio, $principal, $productId);
        
        // 资产记录分页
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

        // 计算总资产和盈亏
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $investorTotalAsset = $latestRecord['total_asset'];
            $investorProfit = $investorTotalAsset - $principal;
        } else {
            // 如果没有资产记录，使用默认公式
            $fundTotalAsset = $shares * $currentNetValue;
            if ($productType === 'A') {
                $fundProfit = $fundTotalAsset - $principal;
                $investorProfit = $fundProfit * $shareRatio;
                $investorTotalAsset = $principal + $investorProfit;
            } else {
                $feeRatio = 0;
                if ($productId && $product) {
                    $feeRatio = floatval($product['dividend_ratio']) / 100;
                }
                $investorTotalAsset = $fundTotalAsset * (1 - $feeRatio);
                $investorProfit = $investorTotalAsset - $principal;
            }
        }

        // 计算日盈亏和日收益率 - 直接使用getInvestorAssetRecords中已经计算好的值
        $dailyProfit = null;
        $dailyRate = null;
        $latestShares = 0;
        $latestTotalAsset = 0;
        $latestPrincipal = 0;
        if (!empty($allAssetRecords)) {
            $latestRecord = $allAssetRecords[0];
            $latestShares = $latestRecord['shares'];
            $latestTotalAsset = $latestRecord['total_asset'];
            $latestPrincipal = $latestRecord['principal'];
            // 直接使用getInvestorAssetRecords中已经计算好的daily_profit和daily_rate
            $dailyProfit = $latestRecord['daily_profit'];
            $dailyRate = $latestRecord['daily_rate'];
        }

        // 获取资金记录总数
        $transferTotalQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferTotalQuery->where('product_id', $productId);
        }
        
        $transferTotal = $transferTotalQuery->count();
        
        $transferTotalPages = max(1, ceil($transferTotal / $pageSize));
        $transferPage = min($transferPage, $transferTotalPages);
        $transferOffset = ($transferPage - 1) * $pageSize;

        // 获取资金记录列表（分页）
        $transfersQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transfersQuery->where('product_id', $productId);
        }
        
        $transfers = $transfersQuery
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

        $currentUser = Db::table('users')->where('id', $userId)->find();

        // 计算转账记录的份额
        $transferSharesCalc = $this->calculateTransferShares($managerId, $userId, $startDate, $shareRatio, $productId);

        // 获取产品列表：按产品名称分组
        $productTransfersQuery = Db::table('transfers')
            ->alias('t')
            ->where('t.from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('t.to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('t.confirmed', 1)
            ->where('t.product_id', 'not null')
            ->where('t.product_id', '<>', '');
        
        // 如果有 product_id 参数，添加过滤条件，只显示该产品
        if ($productId) {
            $productTransfersQuery->where('t.product_id', $productId);
        }
        
        $productTransfers = $productTransfersQuery
            ->field('t.product_id')
            ->group('t.product_id')
            ->order('t.product_id', 'asc')
            ->select()
            ->toArray();

        $productList = [];
        foreach ($productTransfers as $pt) {
            $currentProductId = $pt['product_id'];
            // 从product_id中提取产品名称（去掉基金经理ID）
            $productName = preg_replace('/^\d+/', '', $currentProductId);
            $product = Db::table('products')->where('name', $productName)->find();
            
            if ($product) {
                $productList[] = [
                    'product_id' => $currentProductId,
                    'name' => $product['name'],
                    'product_type' => $product['product_type'],
                    'dividend_method' => $product['dividend_method'],
                    'dividend_ratio' => $product['dividend_ratio'],
                    'remark' => $product['remark']
                ];
            }
        }

        View::assign([
            'pageTitle' => '基金经理详情',
            'currentUser' => $currentUser,
            'manager' => $manager,
            'principal' => $latestPrincipal,
            'shares' => $latestShares,
            'totalAsset' => $latestTotalAsset,
            'profit' => $latestTotalAsset - $latestPrincipal,
            'dailyProfit' => $dailyProfit,
            'dailyRate' => $dailyRate,
            'currentNetValue' => $currentNetValue,
            'transfers' => $transfers,
            'transferSharesCalc' => $transferSharesCalc,
            'assetRecords' => $assetRecords,
            'assetPagination' => $assetPagination,
            'transferPagination' => $transferPagination,
            'managerId' => $managerId,
            'productId' => $productId,
            'productList' => $productList,
            'site_name' => SITE_NAME,
            'csrf_token' => Session::get('csrf_token')
        ]);

        return View::fetch('personal_invest/detail');
    }

    /**
     * 获取投资人资产记录（考虑分成比例）
     * @param int $managerId 基金经理ID
     * @param int $investorId 投资人ID
     * @param string $startDate 开始日期
     * @param float $totalShares 总份额
     * @param float $shareRatio 分成比例（如0.6表示60%）
     * @param float $principal 本金
     * @return array
     */
    private function getInvestorAssetRecords($managerId, $investorId, $startDate, $totalShares, $shareRatio, $principal, $productId = '')
    {
        if ($startDate == '-') {
            return [];
        }
        
        // 获取产品信息（如果有 product_id）
        $productType = 'A'; // 默认类型A
        $dividendRatio = $shareRatio; // 默认使用传入的分成比例
        $feeRatio = 0;
        
        if ($productId) {
            // 从 product_id 中提取产品名称（去掉前面的数字）
            $productName = preg_replace('/^\d+/', '', $productId);
            $product = Db::table('products')->where('name', $productName)->find();
            
            if ($product) {
                $productType = $product['product_type'];
                if ($productType === 'A') {
                    // 类型A使用分红比例
                    $dividendRatio = floatval($product['dividend_ratio']) / 100;
                } else {
                    // 类型B使用手续费比例
                    $feeRatio = floatval($product['dividend_ratio']) / 100;
                }
            }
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

        // 获取该投资人的所有资金记录（按日期升序）
        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $investorId)    // to_user_id是投资人ID
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferQuery->where('product_id', $productId);
        }
        
        $transfers = $transferQuery
            ->order('transfer_date', 'asc')
            ->field('transfer_date, transfer_type, shares, amount')
            ->select()
            ->toArray();

        // 按日期分组计算转入金额、转出金额、转入份额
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
            
            // 获取当天的转入转出数据
            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;
            $todayNetPrincipalIn = isset($principalByDate[$currentDate]) ? $principalByDate[$currentDate] : 0;
            
            // 如果有新增转入，恢复记录
            if ($todayAmountIn > 0) {
                $stoppedRecording = false;
            }
            
            // 如果已停止记录，跳过该天
            if ($stoppedRecording) {
                continue;
            }
            
            // 计算当前份额
            $currentShares = $previousShares;
            // 计算当前本金（与份额计算逻辑相同）
            $currentPrincipal = $previousPrincipal;
            
            if ($todayAmountIn > 0 || $todayAmountOut > 0) {
                // 有资金流转
                $netAmount = $todayAmountIn - $todayAmountOut;
                
                if ($netAmount > 0) {
                    // 净流入：份额 = 前一天份额 + 当天新增份额
                    $currentShares = $previousShares + $todaySharesIn;
                    // 净流入：本金 = 前一日本金 + 当天转入金额
                    $currentPrincipal = $previousPrincipal + $todayAmountIn;
                } else if ($netAmount < 0) {
                    // 净流出：份额 = 前一天份额 * (1 - 当天转出金额 / 上一个交易日总资产)
                    // 净流出：本金 = 前一日本金 * (1 - 当天转出金额 / 上一个交易日总资产)
                    if ($previousTotalAsset > 0) {
                        $ratio = 1 - $todayAmountOut / $previousTotalAsset;
                        $currentShares = $previousShares * $ratio;
                        $currentPrincipal = $previousPrincipal * $ratio;
                    }
                }
            }
            
            // 计算基金总资产（份额 * 净值）
            $fundTotalAsset = $currentShares * $currentNetValue;
            
            // 根据产品类型计算投资人总资产
            if ($productType === 'A') {
                // 类型A：总资产 = 本金 + (份额 × 净值 - 本金) × 分红比例
                $fundProfit = $fundTotalAsset - $currentPrincipal;
                $investorProfit = $fundProfit * $dividendRatio;
                $investorTotalAsset = $currentPrincipal + $investorProfit;
            } else {
                // 类型B：总资产 = (份额 × 净值) × (1 - 手续费)
                $investorTotalAsset = $fundTotalAsset * (1 - $feeRatio);
            }

            // 判断份额是否为0（保留2位小数后）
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

            // 计算日盈亏和日收益率（第一天不计算）
            if ($previousNetValue !== null && $previousTotalAsset !== null) {
                $dailyProfit = $investorTotalAsset - $previousTotalAsset - $todayNetPrincipalIn;
                
                $dailyRate = $previousTotalAsset > 0
                    ? round($dailyProfit / $previousTotalAsset * 100, 2)
                    : 0;
                
                $record['daily_profit'] = $dailyProfit;
                $record['daily_rate'] = $dailyRate;
            }

            $records[] = $record;

            // 如果份额为0，停止后续记录（当天记录，从第二天起不再记录）
            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousNetValue = $currentNetValue;
            $previousTotalAsset = $investorTotalAsset;
            $previousShares = $currentShares;
            $previousPrincipal = $currentPrincipal;
        }

        // 倒序排列（最新的在前面）
        return array_reverse($records);
    }

    private function calculateTransferShares($managerId, $investorId, $startDate, $shareRatio, $productId = '')
    {
        $transferQuery = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $investorId)    // to_user_id是投资人ID
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate);
        
        // 如果有 product_id 参数，添加过滤条件
        if ($productId) {
            $transferQuery->where('product_id', $productId);
        }
        
        $transfers = $transferQuery
            ->order('transfer_date', 'asc')
            ->order('created_at', 'asc')
            ->select()
            ->toArray();

        if (empty($transfers)) {
            return [];
        }

        // 获取净值记录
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

        // 获取转账记录按日期分组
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

        // 获取所有资产记录日期，用于查找前一日
        $assetDates = array_keys($assetRecords);
        
        // 计算每条转账记录的交易份额和剩余份额
        $transferShares = [];
        $runningRemainingShares = 0;
        $runningTotalAsset = 0;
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

    private function calculateConfirmedTransfersShares($investorId, $transfers)
    {
        if (empty($transfers)) {
            return [];
        }

        $result = [];
        
        $managerCache = [];

        foreach ($transfers as $t) {
            $managerId = $t['from_user_id'];
            $transferDate = $t['transfer_date'];
            $transferType = $t['transfer_type'];
            $amount = floatval($t['amount']);
            $cacheKey = $managerId . '_' . $transferDate;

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
            $shareRatio = 0.5; // 默认50%

            if (!isset($managerCache[$managerId])) {
                $netValues = Db::table('net_values')
                    ->where('user_id', $managerId)
                    ->where('value_date', '>=', $startDate)
                    ->order('value_date', 'asc')
                    ->select()
                    ->toArray();

                if (empty($netValues)) {
                    $managerCache[$managerId] = ['empty' => true];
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
                    ->where('to_user_id', $investorId)
                    ->where('from_user_id', $managerId)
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

                $managerCache[$managerId] = [
                    'empty' => false,
                    'netValueMap' => $netValueMap,
                    'assetRecords' => $assetRecords,
                    'runningShares' => [],
                    'runningTotalAsset' => []
                ];
            }

            if ($managerCache[$managerId]['empty']) {
                $result[$t['id']] = [
                    'shares' => floatval($t['shares']),
                    'remaining_shares' => 0,
                    'net_value' => floatval($t['price_per_share'])
                ];
                continue;
            }

            $netValueMap = $managerCache[$managerId]['netValueMap'];
            $assetRecords = $managerCache[$managerId]['assetRecords'];

            if (isset($managerCache[$managerId]['runningShares'][$transferDate])) {
                $baseShares = $managerCache[$managerId]['runningShares'][$transferDate];
                $baseTotalAsset = $managerCache[$managerId]['runningTotalAsset'][$transferDate];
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
                
                $managerCache[$managerId]['runningShares'][$transferDate] = $baseShares;
                $managerCache[$managerId]['runningTotalAsset'][$transferDate] = $baseTotalAsset;
            }

            $runningShares = $managerCache[$managerId]['runningShares'][$transferDate];
            $runningTotalAsset = $managerCache[$managerId]['runningTotalAsset'][$transferDate];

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

            $managerCache[$managerId]['runningShares'][$transferDate] = $remainingShares;
            $managerCache[$managerId]['runningTotalAsset'][$transferDate] = max($investorTotalAssetAfter, $runningTotalAsset);

            $result[$t['id']] = [
                'shares' => round($shares, 2),
                'remaining_shares' => round($remainingShares, 2),
                'net_value' => $pricePerShare
            ];
        }

        return $result;
    }

    public function getNetValueChart()
    {
        $userId = Session::get('user_id');
        $managerId = intval($this->request->get('manager_id', 0));
        $period = $this->request->get('period', '6m');

        if ($managerId <= 0) {
            return json(['code' => 400, 'msg' => '参数错误']);
        }

        $profitSharing = Db::table('profit_sharing')
            ->where('manager_id', $managerId)
            ->where('investor_id', $userId)
            ->where('status', 'active')
            ->find();

        if (!$profitSharing) {
            return json(['code' => 404, 'msg' => '投资关系不存在']);
        }

        $startDate = $profitSharing['start_date'];
        $shareRatio = 0.5; // 默认50%

        $netValues = Db::table('net_values')
            ->where('user_id', $managerId)
            ->where('value_date', '>=', $startDate)
            ->order('value_date', 'asc')
            ->select()
            ->toArray();

        if (empty($netValues)) {
            return json(['code' => 0, 'data' => ['dates' => [], 'net_values' => [], 'returns' => []]]);
        }

        $transfers = Db::table('transfers')
            ->where('from_user_id', $managerId)  // from_user_id是基金经理ID
            ->where('to_user_id', $userId)        // to_user_id是投资人ID（当前用户）
            ->where('confirmed', 1)
            ->where('transfer_date', '>=', $startDate)
            ->order('transfer_date', 'asc')
            ->select()
            ->toArray();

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

        $assetRecords = [];
        $previousShares = 0;
        $previousTotalAsset = 0;
        $previousPrincipal = 0;
        $stoppedRecording = false;

        foreach ($netValues as $nv) {
            $currentDate = $nv['value_date'];
            $currentNetValue = floatval($nv['net_value']);

            $todayAmountIn = isset($amountInByDate[$currentDate]) ? $amountInByDate[$currentDate] : 0;
            $todayAmountOut = isset($amountOutByDate[$currentDate]) ? $amountOutByDate[$currentDate] : 0;
            $todaySharesIn = isset($sharesInByDate[$currentDate]) ? $sharesInByDate[$currentDate] : 0;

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

            $isZeroShares = round($currentShares, 2) <= 0;

            $assetRecords[] = [
                'date' => $currentDate,
                'net_value' => $currentNetValue,
                'shares' => round($currentShares, 2),
                'principal' => round($currentPrincipal, 2),
                'total_asset' => round($investorTotalAsset, 2),
                'is_zero' => $isZeroShares
            ];

            if ($isZeroShares) {
                $stoppedRecording = true;
            }

            $previousShares = $currentShares;
            $previousTotalAsset = $investorTotalAsset;
            $previousPrincipal = $currentPrincipal;
        }

        $assetRecords = array_reverse($assetRecords);

        $today = date('Y-m-d');
        switch ($period) {
            case '1m':
                $filterDate = date('Y-m-d', strtotime('-1 month', strtotime($today)));
                break;
            case '3m':
                $filterDate = date('Y-m-d', strtotime('-3 months', strtotime($today)));
                break;
            case '6m':
                $filterDate = date('Y-m-d', strtotime('-6 months', strtotime($today)));
                break;
            case '1y':
                $filterDate = date('Y-m-d', strtotime('-1 year', strtotime($today)));
                break;
            case 'all':
            default:
                $filterDate = null;
                break;
        }

        $filteredRecords = [];
        if ($filterDate) {
            foreach ($assetRecords as $record) {
                if ($record['date'] >= $filterDate) {
                    $filteredRecords[] = $record;
                }
            }
        } else {
            $filteredRecords = $assetRecords;
        }

        if (empty($filteredRecords)) {
            $filteredRecords = $assetRecords;
        }

        $filteredRecords = array_reverse($filteredRecords);

        $dates = [];
        $netValuesData = [];
        $returns = [];

        $baseNetValue = null;
        foreach ($filteredRecords as $record) {
            $dates[] = $record['date'];
            $netValuesData[] = $record['net_value'];

            if ($baseNetValue === null) {
                $baseNetValue = $record['net_value'];
                $returns[] = 0;
            } else {
                if ($baseNetValue > 0) {
                    $returnRate = round(($record['net_value'] - $baseNetValue) / $baseNetValue * 100, 2);
                    $returns[] = $returnRate;
                } else {
                    $returns[] = 0;
                }
            }
        }

        return json([
            'code' => 0,
            'data' => [
                'dates' => $dates,
                'net_values' => $netValuesData,
                'returns' => $returns
            ]
        ]);
    }

    private function getFriendsList($userId)
    {
        $currentUser = Db::table('users')->where('id', $userId)->find();

        $friends = Db::table('user_friends')
            ->alias('uf')
            ->join('users u', '(uf.friend_id = u.id AND uf.user_id = ' . $userId . ') OR (uf.user_id = u.id AND uf.friend_id = ' . $userId . ')')
            ->whereRaw('(uf.user_id = ? OR uf.friend_id = ?)', [$userId, $userId])
            ->where('uf.status', 'accepted')
            ->field('u.id, u.username, u.real_name')
            ->group('u.id')
            ->select()
            ->toArray();

        $friendIds = array_column($friends, 'id');
        
        if (!in_array($userId, $friendIds)) {
            array_unshift($friends, [
                'id' => $userId,
                'username' => $currentUser['username'],
                'real_name' => $currentUser['real_name']
            ]);
        }

        return $friends;
    }

    private function getManagerInvestorRecords($userId)
    {
        $investorRecords = Db::table('profit_sharing')
            ->alias('ps')
            ->join('users u', 'ps.investor_id = u.id')
            ->where('ps.manager_id', $userId)
            ->where('ps.status', 'active')
            ->field('ps.*, u.username, u.real_name')
            ->order('ps.created_at', 'desc')
            ->select()
            ->toArray();

        $latestNetValue = Db::table('net_values')
            ->where('user_id', $userId)
            ->order('value_date', 'desc')
            ->find();
        $currentNetValue = $latestNetValue ? floatval($latestNetValue['net_value']) : 1;

        foreach ($investorRecords as &$record) {
            $startDate = $record['start_date'];
            $investorId = $record['investor_id'];
            $shareRatio = 0.5; // 默认50%

            $amountIn = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'in')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

            $amountOut = Db::table('transfers')
                ->where('from_user_id', $userId)
                ->where('to_user_id', $investorId)
                ->where('confirmed', 1)
                ->where('transfer_type', 'out')
                ->where('transfer_date', '>=', $startDate)
                ->sum('amount');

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

            $principal = floatval($amountIn) - floatval($amountOut);
            $totalShares = floatval($sharesIn) - floatval($sharesOut);
            
            $totalAsset = $totalShares * $currentNetValue;
            
            $record['shares'] = $totalShares;
            $record['principal'] = $principal;
            $record['total_asset'] = $totalAsset;
            $record['profit'] = $totalAsset - $principal;
        }
        unset($record);

        return $investorRecords;
    }

    private function getAvailableManagers($userId)
    {
        $managers = Db::table('net_values')
            ->alias('nv')
            ->leftJoin('users u', 'nv.user_id = u.id')
            ->where('nv.user_id', '<>', $userId)
            ->where('nv.net_value', '>', 0)
            ->field('u.id as manager_id, u.username, u.real_name, nv.net_value')
            ->order('nv.value_date', 'desc')
            ->group('u.id')
            ->select()
            ->toArray();

        return $managers;
    }
}
