<?php

use think\facade\Route;

Route::get('/', 'index/index');

Route::get('login', 'login/index');
Route::post('login/doLogin', 'login/doLogin');
Route::get('logout', 'login/logout');
Route::get('forgot-password', 'login/forgotPassword');
Route::post('forgot-password', 'login/forgotPassword');
Route::post('send-verify-code', 'login/sendVerifyCode');
Route::post('verify-code', 'login/verifyCode');
Route::post('reset-password', 'login/resetPassword');

// 二维码登录路由
Route::get('qr-login/generate', 'QrLogin/generate');
Route::get('qr-login/status/:sessionId', 'QrLogin/status');
Route::post('qr-login/confirm', 'QrLogin/confirm');
Route::post('qr-login/doLogin/:sessionId', 'QrLogin/doLogin');

// 兼容 /api/qrcode 路径的路由
Route::get('api/qrcode/generate', 'QrLogin/generate');
Route::get('api/qrcode/status/:sessionId', 'QrLogin/status');
Route::post('api/qrcode/confirm', 'QrLogin/confirm');
Route::post('api/qrcode/doLogin/:sessionId', 'QrLogin/doLogin');

Route::group(function() {
    Route::get('index/getNetValueChart', 'index/getNetValueChart');
    Route::get('index', 'index/index');
    Route::get('asset', 'assets/index');
    Route::post('asset', 'assets/index');
    Route::get('assets/getReturnChart', 'assets/getReturnChart');
    Route::get('stocks', 'stocks_controller/index');
    Route::post('stocks', 'stocks_controller/index');
    Route::get('transfers/detail', 'transfers/detail');
    Route::get('transfers/getNetValueChart', 'transfers/getNetValueChart');
    Route::get('transfers', 'transfers/index');
    Route::post('transfers', 'transfers/index');
    Route::get('friends/view/:id', 'friends/view')->pattern(['id' => '\d+']);
    Route::get('friends/getMessages', 'friends/getMessages');
    Route::post('friends/sendMessage', 'friends/sendMessage');
    Route::post('friends/uploadImage', 'friends/uploadImage');
    Route::get('friends/info', 'friends/info');
    Route::get('friends/getUnreadCount', 'friends/getUnreadCount');
    Route::get('friends', 'friends/index');
    Route::post('friends', 'friends/index');
    Route::post('settings/sendBindCode', 'settings/sendBindCode');
    Route::get('settings', 'settings/index');
    Route::post('settings', 'settings/index');
    Route::get('notifications', 'notifications/index');
    Route::post('notifications/markRead', 'notifications/markRead');
    Route::get('net-value/getNetValueChart', 'net_value/getNetValueChart');
    Route::get('net-value', 'net_value/index');
    Route::post('net-value', 'net_value/index');
    Route::get('trading-notes', 'trading_notes/index');
    Route::post('trading-notes', 'trading_notes/index');
    Route::get('trading-notes/add', 'trading_notes/add');
    Route::post('trading-notes/save', 'trading_notes/save');
    Route::post('trading-notes/delete-note', 'trading_notes/deleteNote');
    Route::get('trading-notes/get-draft-list', 'trading_notes/getDraftList');
    Route::get('trading-notes/search-stock', 'trading_notes/searchStock');
    Route::post('trading-notes/add-tag', 'trading_notes/addTag');
    Route::post('trading-notes/delete-tag', 'trading_notes/deleteTag');
    Route::get('trading-notes/get-my-tags', 'trading_notes/getMyTags');
    Route::get('personal-invest/detail', 'personal_invest/detail');
    Route::get('personal-invest/getNetValueChart', 'personal_invest/getNetValueChart');
    Route::get('personal-invest', 'personal_invest/index');
    Route::post('personal-invest', 'personal_invest/index');
    Route::get('feedback/detail', 'feedback/detail');
    Route::post('feedback/submit', 'feedback/submit');
    Route::post('feedback/close', 'feedback/close');
    Route::post('feedback/delete', 'feedback/delete');
    Route::post('feedback/reply', 'feedback/reply');
    Route::post('feedback/updateStatus', 'feedback/updateStatus');
    Route::get('feedback', 'feedback/index');
    Route::get('help/downloadApp', 'feedback/downloadApp');
    Route::get('help/getAppInfo', 'feedback/getAppInfo');
})->middleware(\app\middleware\Auth::class);

// 公开的文件访问路由（需要登录）
Route::get('file/show/:id', 'File/show');
Route::get('file/avatar/:id', 'File/avatar');

Route::group('api', function() {
    Route::post('login', 'api/login');
    Route::post('logout', 'api/logout');
    Route::get('checkLogin', 'api/checkLogin');
    Route::get('check-login', 'api/checkLogin');
    Route::post('verify-second-password', 'api/verifySecondPassword');
    Route::get('stock', 'api/getStockData');
    Route::get('stocks', 'api/getMultipleStocks');
    Route::get('indices', 'api/getIndices');
    Route::get('userInfo', 'api/userInfo');
    Route::get('mmSession', 'api/mmSession');
    Route::get('mm/notices', 'api/mmNotices');
    Route::get('mm/app-latest', 'api/mmAppLatest');
    Route::get('user-info', 'api/getUserInfo');
    Route::get('user-info-by-username', 'api/getUserInfoByUsername');
    Route::get('csrfToken', 'api/csrfToken');
    Route::get('csrf-token', 'api/getCsrfToken');
    Route::get('friend-info', 'api/friendInfo');
    Route::get('investor-asset', 'api/investorAsset');
    Route::get('my-fund-asset', 'api/myFundAsset');
    Route::get('investor-detail', 'api/getInvestorDetail');
    Route::get('friend-list', 'friends/getFriendList');
    Route::get('friends/getFriendList', 'api/getFriendList');
    Route::get('friends/getMessages', 'api/getMessages');
    Route::post('friends/sendMessage', 'api/sendMessage');
    Route::post('friends/uploadImage', 'api/uploadImage');
    Route::get('friends/getUnreadCount', 'api/getUnreadCount');
    Route::get('notifications/unread-count', 'notifications/unreadCount');
    Route::get('notifications', 'api/getNotifications');
    Route::post('notifications/markRead', 'api/markRead');
    Route::get('market-stats', 'api/getMarketStats');
    Route::get('index-intraday', 'api/getIndexIntraday');
    Route::get('assets', 'api/getAssets');
    Route::post('assets', 'api/addAsset');
    Route::get('assets/getReturnChart', 'api/getReturnChart');
    Route::get('index/getNetValueChart', 'api/getNetValueChart');
    Route::get('transfers', 'api/getTransfers');
    Route::post('transfers', 'api/addTransfer');
    Route::get('investors', 'api/getInvestors');
    Route::get('personal-invest', 'api/getFundRecords');
    Route::post('personal-invest', 'personal_invest/index');
    Route::post('feedback/submit', 'api/submitFeedback');
    Route::get('feedback/list', 'api/getFeedbackList');
    Route::get('feedback/detail', 'api/getFeedbackDetail');
    Route::get('help/getAppInfo', 'api/getAppInfo');
    Route::get('help/downloadApp', 'api/downloadApp');
    Route::get('help/docs', 'api/getHelpDocs');
    Route::get('donate/info', 'api/getDonateInfo');
    Route::get('stock-data', 'api/getStockData');
    Route::get('getStockWatchlist', 'api/getStockWatchlist');
    Route::get('getStockHoldings', 'api/getStockHoldings');
    Route::get('getStockTransactions', 'api/getStockTransactions');
    Route::get('trading-notes/get', 'api/getTradingNote');
    Route::get('my-dividends', 'api/getMyDividends');
    Route::get('getMyDividends', 'api/getMyDividends');
    Route::get('deleteAsset', 'api/deleteAsset');
    Route::get('getSystemConfig', 'api/getSystemConfig');
    Route::get('getProfitDetail', 'api/getProfitDetail');
    Route::get('profit-detail', 'api/getProfitDetail');
    Route::get('personal-invest-stats', 'api/getPersonalInvestStats');
    Route::get('my-invest-funds', 'api/getMyInvestFunds');
    Route::get('personal-invest-transfers', 'api/getPersonalInvestTransfers');
    Route::get('invest-fund-detail', 'api/getInvestFundDetail');
    Route::get('my-investors', 'api/getMyInvestors');
    Route::get('invest-records', 'api/getInvestRecords');
    Route::get('holdings', 'api/getHoldings');
    Route::post('update-friend-remark', 'api/updateFriendRemark');
    Route::post('set-friend-mute', 'api/setFriendMute');
    Route::get('get-friend-mute', 'api/getFriendMute');
    Route::post('settings', 'api/settings');
    Route::get('searchUser', 'api/searchUser');
    Route::get('search-user', 'api/searchUser');
    Route::get('user-info', 'api/getUserInfo');
    Route::get('check-friend-status', 'api/checkFriendStatus');
    Route::post('send-friend-request', 'api/sendFriendRequest');
    Route::post('friends', 'api/friends');
    Route::get('todo-items', 'api/getTodoItems');
    Route::post('confirm-transfer', 'api/confirmTransfer');
    Route::post('reject-transfer', 'api/rejectTransfer');
    Route::post('cancel-transfer', 'api/cancelTransfer');
    Route::post('cancel-delete-request', 'api/cancelDeleteRequest');
    Route::post('confirm-delete-transfer', 'api/confirmDeleteTransfer');
    Route::post('confirm-investor-change', 'api/confirmInvestorChange');
    Route::post('reject-investor-change', 'api/rejectInvestorChange');
    Route::post('edit-investor', 'api/editInvestor');
    Route::post('cancel-edit-request', 'api/cancelEditRequest');
    Route::get('manager-products', 'api/getManagerProducts');
    Route::get('products', 'api/getProducts');
    Route::get('t-trading-notes', 'api/getTTradingNotes');
    Route::get('my-fund-transfers', 'api/getMyFundTransfers');
    Route::get('myFundTransfers', 'api/getMyFundTransfers');
});

// 指数管理路由 - 使用 AdminAuth 中间件（控制器也定义了此中间件，确保权限验证）
Route::group('admin/indices', function() {
    Route::get('', 'admin.indices/index');
    Route::post('', 'admin.indices/index');
    Route::post('fetchToday', 'admin.indices/fetchToday');
})->middleware(\app\middleware\AdminAuth::class);

// 自动获取指数路由 - 不需要登录，通过Token验证
Route::get('auto-fetch-indices', 'auto_fetch_indices/index');

// 测试路由
Route::get('test/user/:id', 'test/user');
Route::get('test', 'test/index');

// 独立的用户查看路由
Route::get('user-view/:id', 'admin.users/view');

// 管理后台访问验证路由
Route::get('admin-access', 'admin.admin_access/index');
Route::post('admin-access', 'admin.admin_access/index');

Route::group('admin', function() {
    Route::get('', 'admin.index/index');
    Route::post('', 'admin.index/index');
    Route::get('index', 'admin.index/index');
    Route::post('index', 'admin.index/index');
    Route::get('users/view/:id', 'admin.users/view');
    Route::get('users/getChatRecords', 'admin.users/getChatRecords');
    Route::get('users/getAssets', 'admin.users/getAssets');
    Route::get('users/getTransfers', 'admin.users/getTransfers');
    Route::get('users/getStocks', 'admin.users/getStocks');
    Route::get('users/getFriends', 'admin.users/getFriends');
    Route::get('users/getOperations', 'admin.users/getOperations');
    Route::get('users', 'admin.users/index');
    Route::post('users', 'admin.users/index');
    Route::post('settings/saveOssConfig', 'admin.settings/saveOssConfig');
    Route::get('settings/getOssConfig', 'admin.settings/getOssConfig');
    Route::post('settings/testOss', 'admin.settings/testOss');
    Route::get('settings/getSystemInfo', 'admin.settings/getSystemInfo');
    Route::get('products', 'admin.products/index');
    Route::post('products', 'admin.products/index');
    Route::get('settings', 'admin.settings/index');
    Route::post('settings', 'admin.settings/index');
    Route::get('files', 'admin.files/index');
    Route::post('files/upload', 'admin.files/upload');
    Route::post('files/uploadApp', 'admin.files/uploadApp');
    Route::post('files/delete', 'admin.files/delete');
    Route::post('files/deleteApp', 'admin.files/deleteApp');
    Route::post('files/pushApp', 'admin.files/pushApp');
    Route::get('files/view/:id', 'admin.files/view');
    Route::get('files/getFileContent', 'admin.files/getFileContent');
    Route::get('files/downloadApp', 'admin.files/downloadApp');
    Route::post('files/uploadDonateImage', 'admin.files/uploadDonateImage');
    Route::get('stock-data', 'admin.stock-data/index');
    Route::post('stock-data', 'admin.stock-data/index');
    Route::get('stock-data/sync', 'admin.stock-data/sync');
    Route::get('stock-data/export', 'admin.stock-data/export');
    Route::get('trading-notes', 'admin.trading-notes/index');
    Route::post('trading-notes', 'admin.trading-notes/index');
    Route::get('help', 'admin.help/index');
    Route::post('help', 'admin.help/index');
    Route::get('logs', 'admin.logs/index');
    Route::get('login-logs', 'admin.login_logs/index');
})->middleware(\app\middleware\AdminAuth::class);
