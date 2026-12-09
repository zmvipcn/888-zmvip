package cn.zmvip.z888.api;

public class ApiConfig {
    public static final String BASE_URL = "https://888.zmvip.cn";
    
    public static final String LOGIN_PAGE_URL = "https://888.zmvip.cn/login";
    public static final String LOGIN_API_URL = "https://888.zmvip.cn/login/doLogin";
    public static final String LOGIN_PAGE = "/login";
    public static final String API_LOGIN = "/api/login";
    public static final String API_LOGOUT = "/api/logout";
    public static final String API_CHECK_LOGIN = "/api/checkLogin";
    public static final String API_VERIFY_SECOND_PASSWORD = "/api/verify-second-password";
    public static final String API_USER_INFO = "/api/userInfo";
    public static final String API_MM_SESSION = "/api/mmSession";
    public static final String API_MM_NOTICES = "/api/mm/notices";
    public static final String API_MM_APP_LATEST = "/api/mm/app-latest";
    public static final String API_CSRF_TOKEN = "/api/csrfToken";
    
    public static final String API_ASSETS = "/api/assets";
    public static final String API_ASSETS_ADD = "/api/assets";
    public static final String API_ASSETS_DELETE = "/api/deleteAsset";
    public static final String API_ASSETS_RETURN_CHART = "/api/getReturnChart";
    
    public static final String API_NET_VALUE_CHART = "/api/index/getNetValueChart";
    
    public static final String API_TRANSFERS = "/api/transfers";
    public static final String API_TRANSFERS_ADD = "/api/transfers";
    public static final String API_TRANSFERS_CONFIRM = "/transfers/confirm";
    public static final String API_TRANSFERS_DELETE = "/transfers/delete";
    public static final String API_INVESTOR_DETAIL = "/transfers/detail";
    public static final String API_INVESTOR_CHART = "/transfers/getNetValueChart";
    
    public static final String API_FRIENDS = "/api/friends";
    public static final String API_FRIENDS_LIST = "/api/friends/getFriendList";
    public static final String API_FRIENDS_MESSAGES = "/api/friends/getMessages";
    public static final String API_FRIENDS_SEND_MESSAGE = "/api/friends/sendMessage";
    public static final String API_FRIENDS_UPLOAD_IMAGE = "/api/friends/uploadImage";
    public static final String API_FRIENDS_UNREAD_COUNT = "/api/friends/getUnreadCount";
    public static final String API_UPDATE_FRIEND_REMARK = "/api/update-friend-remark";
    public static final String API_SET_FRIEND_MUTE = "/api/set-friend-mute";
    public static final String API_GET_FRIEND_MUTE = "/api/get-friend-mute";
    
    public static final String API_NOTIFICATIONS = "/api/notifications";
    public static final String API_NOTIFICATIONS_LIST = "/notifications/list";
    public static final String API_NOTIFICATIONS_UNREAD_COUNT = "/notifications/unreadCount";
    public static final String API_NOTIFICATIONS_MARK_READ = "/api/notifications/markRead";
    
    public static final String API_SETTINGS = "/api/settings";
    public static final String API_SETTINGS_SEND_CODE = "/api/settings/sendBindCode";
    
    public static final String API_FEEDBACK = "/api/feedback";
    public static final String API_FEEDBACK_SUBMIT = "/api/feedback/submit";
    public static final String API_FEEDBACK_LIST = "/api/feedback/list";
    public static final String API_FEEDBACK_DETAIL = "/api/feedback/detail";
    
    public static final String API_PERSONAL_INVEST = "/api/personal-invest";
    public static final String API_PERSONAL_INVEST_DETAIL = "/api/personal-invest/detail";
    public static final String API_PERSONAL_INVEST_CHART = "/api/personal-invest/getNetValueChart";
    
    public static final String API_APP_INFO = "/api/help/getAppInfo";
    public static final String API_DOWNLOAD_APP = "/api/help/downloadApp";
    public static final String API_SYSTEM_CONFIG = "/api/getSystemConfig";
    public static final String API_PROFIT_DETAIL = "/api/getProfitDetail";
    
    public static final String API_FORGOT_PASSWORD_SEND_CODE = "/login/sendVerifyCode";
    public static final String API_FORGOT_PASSWORD_VERIFY_CODE = "/login/verifyCode";
    public static final String API_FORGOT_PASSWORD_RESET = "/login/resetPassword";
    
    public static final String API_ADMIN = "/admin";
    
    public static final String API_INVESTORS = "/api/investors";
    
    public static final String API_PERSONAL_INVEST_STATS = "/api/personal-invest-stats";
    public static final String API_MY_INVEST_FUNDS = "/api/my-invest-funds";
    public static final String API_PERSONAL_INVEST_TRANSFERS = "/api/personal-invest-transfers";
    public static final String API_INVEST_FUND_DETAIL = "/api/invest-fund-detail";
    
    public static final String API_STOCK_WATCHLIST = "/api/getStockWatchlist";
    public static final String API_STOCK_HOLDINGS = "/api/getStockHoldings";
    public static final String API_STOCK_TRANSACTIONS = "/api/getStockTransactions";
    
    public static final String API_CHANGE_SECOND_PASSWORD = "/api/change_second_password";
    
    public static final String API_INDICES = "/api/indices";
    
    public static final String API_QR_LOGIN_CONFIRM = "/qr-login/confirm";
    public static final String API_SEARCH_USER = "/api/searchUser";
    public static final String API_CHECK_FRIEND_STATUS = "/api/check-friend-status";
    public static final String API_SEND_FRIEND_REQUEST = "/api/send-friend-request";
    public static final String API_TODO_ITEMS = "/api/todo-items";
    public static final String API_CONFIRM_TRANSFER = "/api/confirm-transfer";
    public static final String API_REJECT_TRANSFER = "/api/reject-transfer";
    public static final String API_CANCEL_TRANSFER = "/api/cancel-transfer";
    public static final String API_CANCEL_DELETE_REQUEST = "/api/cancel-delete-request";
    public static final String API_CONFIRM_DELETE_TRANSFER = "/api/confirm-delete-transfer";
    public static final String API_CONFIRM_INVESTOR_CHANGE = "/api/confirm-investor-change";
    public static final String API_REJECT_INVESTOR_CHANGE = "/api/reject-investor-change";
    public static final String API_EDIT_INVESTOR = "/api/edit-investor";
    public static final String API_CANCEL_EDIT_REQUEST = "/api/cancel-edit-request";
    public static final String API_INVESTOR_DETAIL_NEW = "/api/investor-detail";
    public static final String API_INVESTOR_ASSET = "/api/investor-asset";
    public static final String API_MY_FUND_ASSET = "/api/my-fund-asset";
    public static final String API_MANAGER_PRODUCTS = "/api/manager-products";
    public static final String API_PRODUCTS = "/api/products";
    public static final String API_T_TRADING_NOTES = "/api/t-trading-notes";
}
