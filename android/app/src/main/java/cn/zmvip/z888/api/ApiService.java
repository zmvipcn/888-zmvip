package cn.zmvip.z888.api;

import android.text.TextUtils;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.reflect.TypeToken;

import java.io.File;
import java.io.IOException;
import java.lang.reflect.Type;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.List;
import java.util.Map;

import cn.zmvip.z888.model.ApiResponse;
import cn.zmvip.z888.model.ChatMessage;
import cn.zmvip.z888.model.DailyAsset;
import cn.zmvip.z888.model.Feedback;
import cn.zmvip.z888.model.Friend;
import cn.zmvip.z888.model.FundRecord;
import cn.zmvip.z888.model.Investor;
import cn.zmvip.z888.model.LoginResponse;
import cn.zmvip.z888.model.NetValue;
import cn.zmvip.z888.model.Notification;
import cn.zmvip.z888.model.PersonalInvestStats;
import cn.zmvip.z888.model.PersonalInvestTransfer;
import cn.zmvip.z888.model.Transfer;
import cn.zmvip.z888.model.User;
import cn.zmvip.z888.model.AppVersion;
import cn.zmvip.z888.model.ProfitDetail;
import okhttp3.FormBody;
import okhttp3.MediaType;
import okhttp3.MultipartBody;
import okhttp3.OkHttpClient;
import okhttp3.Request;
import okhttp3.RequestBody;
import okhttp3.Response;

public class ApiService {
    
    private static final Gson gson = new GsonBuilder().create();
    private static final MediaType JSON = MediaType.parse("application/json; charset=utf-8");
    
    private static OkHttpClient getClient() {
        return ApiClient.getClient();
    }
    
    public static String get(String url) throws IOException {
        String fullUrl = url.startsWith("http") ? url : ApiConfig.BASE_URL + url;
        android.util.Log.d("ApiService", "GET 请求: " + fullUrl);
        Request request = new Request.Builder()
                .url(fullUrl)
                .get()
                .build();
        
        try (Response response = getClient().newCall(request).execute()) {
            android.util.Log.d("ApiService", "GET 响应状态码: " + response.code());
            if (response.isSuccessful() && response.body() != null) {
                String body = response.body().string();
                android.util.Log.d("ApiService", "GET 响应内容: " + body);
                return body;
            }
            throw new IOException("Request failed: " + response.code());
        }
    }
    
    private static String post(String url, Map<String, String> params) throws IOException {
        String fullUrl = url.startsWith("http") ? url : ApiConfig.BASE_URL + url;
        android.util.Log.d("ApiService", "POST 请求: " + fullUrl);
        android.util.Log.d("ApiService", "POST 参数数量: " + (params != null ? params.size() : 0));
        
        FormBody.Builder formBuilder = new FormBody.Builder();
        if (params != null) {
            for (Map.Entry<String, String> entry : params.entrySet()) {
                String value = entry.getValue();
                if (entry.getKey().equals("password")) {
                    value = "***";
                }
                android.util.Log.d("ApiService", "  " + entry.getKey() + ": [" + value + "]");
                formBuilder.add(entry.getKey(), entry.getValue());
            }
        }
        FormBody formBody = formBuilder.build();
        
        android.util.Log.d("ApiService", "表单内容大小: " + formBody.size());
        for (int i = 0; i < formBody.size(); i++) {
            String value = formBody.value(i);
            if (formBody.name(i).equals("password")) {
                value = "***";
            }
            android.util.Log.d("ApiService", "  表单 " + formBody.name(i) + ": [" + value + "]");
        }
        
        Request request = new Request.Builder()
                .url(fullUrl)
                .post(formBody)
                .build();
        
        try (Response response = getClient().newCall(request).execute()) {
            android.util.Log.d("ApiService", "POST 响应状态码: " + response.code());
            if (response.isSuccessful() && response.body() != null) {
                String body = response.body().string();
                android.util.Log.d("ApiService", "POST 响应内容: " + body);
                return body;
            }
            throw new IOException("Request failed: " + response.code());
        }
    }
    
    private static String postJson(String url, Object data) throws IOException {
        String fullUrl = url.startsWith("http") ? url : ApiConfig.BASE_URL + url;
        String json = gson.toJson(data);
        android.util.Log.d("ApiService", "POST JSON URL: " + fullUrl);
        android.util.Log.d("ApiService", "POST JSON: " + json);
        RequestBody body = RequestBody.create(json, JSON);
        
        Request request = new Request.Builder()
                .url(fullUrl)
                .post(body)
                .header("Content-Type", "application/json")
                .build();
        
        try (Response response = getClient().newCall(request).execute()) {
            android.util.Log.d("ApiService", "JSON 响应状态码: " + response.code());
            if (response.isSuccessful() && response.body() != null) {
                String bodyStr = response.body().string();
                android.util.Log.d("ApiService", "JSON 响应内容: " + bodyStr);
                return bodyStr;
            }
            throw new IOException("Request failed: " + response.code());
        }
    }
    
    public static String getCsrfTokenFromLoginPage() throws IOException {
        android.util.Log.d("ApiService", "访问登录页面获取 CSRF token: " + ApiConfig.LOGIN_PAGE_URL);
        Request request = new Request.Builder()
                .url(ApiConfig.LOGIN_PAGE_URL)
                .get()
                .build();
        try (Response response = getClient().newCall(request).execute()) {
            if (response.isSuccessful() && response.body() != null) {
                String html = response.body().string();
                String csrfToken = extractCsrfToken(html);
                if (csrfToken != null) {
                    android.util.Log.d("ApiService", "从登录页面获取 CSRF token: " + csrfToken);
                    cn.zmvip.z888.utils.PreferenceManager.setCsrfToken(csrfToken);
                    return csrfToken;
                }
            }
        }
        return null;
    }
    
    private static String extractCsrfToken(String html) {
        if (html == null) return null;
        String pattern = "name=\"csrf_token\" value=\"";
        int start = html.indexOf(pattern);
        if (start == -1) return null;
        start += pattern.length();
        int end = html.indexOf("\"", start);
        if (end == -1) return null;
        return html.substring(start, end);
    }
    
    public static ApiResponse<LoginResponse> login(String username, String password) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("username", username);
        params.put("password", password);
        
        String response = post(ApiConfig.API_LOGIN, params);
        Type type = new TypeToken<ApiResponse<LoginResponse>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> logout() throws IOException {
        String response = get(ApiConfig.API_LOGOUT);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> checkLogin() throws IOException {
        String response = get(ApiConfig.API_CHECK_LOGIN);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<User> getUserInfo() throws IOException {
        String response = get(ApiConfig.API_USER_INFO);
        Type type = new TypeToken<ApiResponse<User>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, String>> getCsrfToken() throws IOException {
        android.util.Log.d("ApiService", "获取 CSRF token: " + ApiConfig.BASE_URL + ApiConfig.API_CSRF_TOKEN);
        String response = get(ApiConfig.API_CSRF_TOKEN);
        android.util.Log.d("ApiService", "CSRF token 响应: " + response);
        Type type = new TypeToken<ApiResponse<Map<String, String>>>(){}.getType();
        ApiResponse<Map<String, String>> result = gson.fromJson(response, type);
        if (result != null && result.isSuccess() && result.getData() != null) {
            String token = result.getData().get("token");
            if (token != null) {
                android.util.Log.d("ApiService", "保存 CSRF token: " + token);
                cn.zmvip.z888.utils.PreferenceManager.setCsrfToken(token);
            }
        }
        return result;
    }
    
    public static ApiResponse<Map<String, Object>> getAssets(int page) throws IOException {
        String response = get(ApiConfig.API_ASSETS + "?page=" + page);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> addAsset(String assetDate, double totalAsset, double cash, double stockValue, boolean forceAdd) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("asset_date", assetDate);
        params.put("total_asset", String.valueOf(totalAsset));
        params.put("cash", String.valueOf(cash));
        params.put("stock_value", String.valueOf(stockValue));
        params.put("force_add", forceAdd ? "1" : "0");
        
        String response = post(ApiConfig.API_ASSETS_ADD, params);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> deleteAsset(int assetId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("asset_id", String.valueOf(assetId));
        
        String response = post(ApiConfig.API_ASSETS_DELETE, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getReturnChart(String period, String startDate, String endDate) throws IOException {
        String url = ApiConfig.API_ASSETS_RETURN_CHART + "?period=" + period;
        if (!TextUtils.isEmpty(startDate)) {
            url += "&start_date=" + startDate;
        }
        if (!TextUtils.isEmpty(endDate)) {
            url += "&end_date=" + endDate;
        }
        
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getNetValueChart(String period) throws IOException {
        String response = get(ApiConfig.API_NET_VALUE_CHART + "?period=" + period);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Transfer>> getTransfers(int page) throws IOException {
        String response = get(ApiConfig.API_TRANSFERS + "?page=" + page);
        Type type = new TypeToken<ApiResponse<List<Transfer>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getMyTransfers() throws IOException {
        String response = get(ApiConfig.API_TRANSFERS + "?page=1");
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> addTransfer(String transferType, int friendId, double amount, String transferDate, String notes, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_type", transferType);
        params.put("friend_id", String.valueOf(friendId));
        params.put("amount", String.valueOf(amount));
        params.put("transfer_date", transferDate);
        params.put("notes", notes);
        params.put("second_password", secondPassword);
        
        String response = post(ApiConfig.API_TRANSFERS_ADD, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> addTransferRequest(String transferType, int managerId, double amount, String transferDate, String notes, String secondPassword, String productId, String productName) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "add_transfer_request");
        params.put("transfer_type", transferType);
        params.put("manager_id", String.valueOf(managerId));
        params.put("amount", String.valueOf(amount));
        params.put("transfer_date", transferDate);
        params.put("notes", notes);
        params.put("second_password", secondPassword);
        if (productId != null && !productId.isEmpty()) {
            params.put("product_id", productId);
        }
        if (productName != null && !productName.isEmpty()) {
            params.put("product_name", productName);
        }
        
        String response = post(ApiConfig.API_PERSONAL_INVEST, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    @SuppressWarnings("unchecked")
    public static ApiResponse<List<Friend>> getFriends() throws IOException {
        String response = get(ApiConfig.API_FRIENDS_LIST);
        android.util.Log.d("ApiService", "getFriends 原始响应: " + response);
        
        try {
            // 直接解析为 ApiResponse<List<Friend>>
            Type type = new TypeToken<ApiResponse<List<Friend>>>(){}.getType();
            ApiResponse<List<Friend>> result = gson.fromJson(response, type);
            
            if (result != null) {
                if (result.isSuccess()) {
                    android.util.Log.d("ApiService", "getFriends 解析成功，好友数量: " + (result.getData() != null ? result.getData().size() : 0));
                    return result;
                } else {
                    android.util.Log.d("ApiService", "getFriends 响应失败: " + result.getMessage());
                    return result;
                }
            }
            
            return new ApiResponse<>(500, "无法解析好友数据", null);
            
        } catch (Exception e) {
            android.util.Log.e("ApiService", "getFriends 解析异常", e);
            return new ApiResponse<>(500, "解析异常: " + e.getMessage(), null);
        }
    }
    
    public static ApiResponse<List<ChatMessage>> getMessages(int friendId, int lastId) throws IOException {
        String url = ApiConfig.API_FRIENDS_MESSAGES + "?friend_id=" + friendId;
        if (lastId > 0) {
            url += "&last_id=" + lastId;
        }
        
        String response = get(url);
        Type type = new TypeToken<ApiResponse<List<ChatMessage>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<ChatMessage> sendMessage(int friendId, String content, String messageType) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("friend_id", String.valueOf(friendId));
        params.put("content", content);
        params.put("message_type", messageType);
        
        String response = post(ApiConfig.API_FRIENDS_SEND_MESSAGE, params);
        Type type = new TypeToken<ApiResponse<ChatMessage>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<ChatMessage>> uploadImage(int friendId, File imageFile) throws IOException {
        OkHttpClient client = getClient();
        
        MultipartBody.Builder builder = new MultipartBody.Builder()
                .setType(MultipartBody.FORM)
                .addFormDataPart("friend_id", String.valueOf(friendId));
        
        RequestBody fileBody = RequestBody.create(imageFile, MediaType.parse("image/*"));
        builder.addFormDataPart("image", imageFile.getName(), fileBody);
        
        Request request = new Request.Builder()
                .url(ApiConfig.BASE_URL + ApiConfig.API_FRIENDS_UPLOAD_IMAGE)
                .post(builder.build())
                .build();
        
        try (Response response = client.newCall(request).execute()) {
            if (!response.isSuccessful()) {
                throw new IOException("Unexpected code " + response);
            }
            String responseBody = response.body() != null ? response.body().string() : "";
            Type type = new TypeToken<ApiResponse<List<ChatMessage>>>(){}.getType();
            return gson.fromJson(responseBody, type);
        }
    }
    
    public static ApiResponse<Integer> getUnreadCount() throws IOException {
        String response = get(ApiConfig.API_FRIENDS_UNREAD_COUNT);
        Type type = new TypeToken<ApiResponse<Integer>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Notification>> getNotifications(int page) throws IOException {
        String response = get(ApiConfig.API_NOTIFICATIONS + "?page=" + page);
        Type type = new TypeToken<ApiResponse<List<Notification>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> markNotificationRead(int notificationId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", String.valueOf(notificationId));
        
        String response = post(ApiConfig.API_NOTIFICATIONS_MARK_READ, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> markAllNotificationsRead() throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", "0");
        
        String response = post(ApiConfig.API_NOTIFICATIONS_MARK_READ, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<cn.zmvip.z888.model.TodoItem>> getTodoItems() throws IOException {
        String response = get(ApiConfig.API_TODO_ITEMS);
        Type type = new TypeToken<ApiResponse<List<cn.zmvip.z888.model.TodoItem>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Investor>> getInvestors() throws IOException {
        String response = get(ApiConfig.API_INVESTORS);
        Type type = new TypeToken<ApiResponse<List<Investor>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    

    
    public static ApiResponse<Map<String, Object>> getInvestorDetail(int investorId, int assetPage, int transferPage) throws IOException {
        String url = ApiConfig.API_INVESTOR_DETAIL_NEW + "?id=" + investorId;
        url += "&asset_page=" + assetPage;
        url += "&transfer_page=" + transferPage;
        
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getInvestorAsset(int investorId, String date) throws IOException {
        String url = ApiConfig.API_INVESTOR_ASSET + "?id=" + investorId;
        if (date != null && !date.isEmpty()) {
            url += "&date=" + date;
        }
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<FundRecord>> getFundRecords() throws IOException {
        String response = get(ApiConfig.API_PERSONAL_INVEST);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        ApiResponse<List<Map<String, Object>>> apiResponse = gson.fromJson(response, type);
        
        if (apiResponse != null && apiResponse.isSuccess() && apiResponse.getData() != null) {
            List<FundRecord> fundRecords = new ArrayList<>();
            for (Map<String, Object> item : apiResponse.getData()) {
                FundRecord record = new FundRecord();
                
                if (item.containsKey("investor_id")) {
                    Object investorIdObj = item.get("investor_id");
                    if (investorIdObj instanceof Number) {
                        record.setInvestorId(((Number) investorIdObj).intValue());
                    }
                }
                if (item.containsKey("manager_id")) {
                    Object managerIdObj = item.get("manager_id");
                    if (managerIdObj instanceof Number) {
                        record.setManagerId(((Number) managerIdObj).intValue());
                    }
                }
                if (item.containsKey("username")) {
                    record.setUsername((String) item.get("username"));
                }
                if (item.containsKey("real_name")) {
                    record.setRealName((String) item.get("real_name"));
                }
                if (item.containsKey("principal")) {
                    Object principalObj = item.get("principal");
                    if (principalObj instanceof Number) {
                        record.setPrincipal(((Number) principalObj).doubleValue());
                    }
                }
                if (item.containsKey("shares")) {
                    Object sharesObj = item.get("shares");
                    if (sharesObj instanceof Number) {
                        record.setShares(((Number) sharesObj).doubleValue());
                    }
                }
                if (item.containsKey("total_asset")) {
                    Object totalAssetObj = item.get("total_asset");
                    if (totalAssetObj instanceof Number) {
                        record.setTotalAsset(((Number) totalAssetObj).doubleValue());
                    }
                }
                if (item.containsKey("profit")) {
                    Object profitObj = item.get("profit");
                    if (profitObj instanceof Number) {
                        record.setProfit(((Number) profitObj).doubleValue());
                    }
                }
                if (item.containsKey("created_at")) {
                    record.setCreatedAt((String) item.get("created_at"));
                }
                if (item.containsKey("remark")) {
                    record.setRemark((String) item.get("remark"));
                }
                if (item.containsKey("notes")) {
                    record.setNotes((String) item.get("notes"));
                }
                
                fundRecords.add(record);
            }
            
            ApiResponse<List<FundRecord>> result = new ApiResponse<>();
            result.setCode(apiResponse.getCode());
            result.setMessage(apiResponse.getMessage());
            result.setData(fundRecords);
            return result;
        }
        
        return new ApiResponse<>();
    }

    public static ApiResponse<List<FundRecord>> getAvailableManagers() throws IOException {
        String response = get(ApiConfig.API_PERSONAL_INVEST + "?action=get_available_managers");
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        ApiResponse<List<Map<String, Object>>> apiResponse = gson.fromJson(response, type);

        if (apiResponse != null && apiResponse.isSuccess() && apiResponse.getData() != null) {
            List<FundRecord> managers = new ArrayList<>();
            for (Map<String, Object> item : apiResponse.getData()) {
                FundRecord record = new FundRecord();

                if (item.containsKey("manager_id")) {
                    Object managerIdObj = item.get("manager_id");
                    if (managerIdObj instanceof Number) {
                        record.setManagerId(((Number) managerIdObj).intValue());
                    }
                }
                if (item.containsKey("username")) {
                    record.setUsername((String) item.get("username"));
                } else if (item.containsKey("real_name")) {
                    record.setRealName((String) item.get("real_name"));
                }

                managers.add(record);
            }

            ApiResponse<List<FundRecord>> result = new ApiResponse<>();
            result.setCode(apiResponse.getCode());
            result.setMessage(apiResponse.getMessage());
            result.setData(managers);
            return result;
        }

        return new ApiResponse<>();
    }

    public static ApiResponse<List<FundRecord>> getMyInvestFunds() throws IOException {
        String response = get(ApiConfig.API_MY_INVEST_FUNDS);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        ApiResponse<List<Map<String, Object>>> apiResponse = gson.fromJson(response, type);

        if (apiResponse != null && apiResponse.isSuccess() && apiResponse.getData() != null) {
            List<FundRecord> funds = new ArrayList<>();
            for (Map<String, Object> item : apiResponse.getData()) {
                FundRecord record = new FundRecord();
                if (item.containsKey("manager_id")) {
                    Object id = item.get("manager_id");
                    if (id instanceof Number) record.setManagerId(((Number) id).intValue());
                }
                if (item.containsKey("username")) record.setUsername((String) item.get("username"));
                if (item.containsKey("real_name")) record.setRealName((String) item.get("real_name"));
                if (item.containsKey("product_id")) record.setProductId((String) item.get("product_id"));
                if (item.containsKey("product_name")) record.setProductName((String) item.get("product_name"));
                if (item.containsKey("total_asset")) {
                    Object ta = item.get("total_asset");
                    if (ta instanceof Number) record.setTotalAsset(((Number) ta).doubleValue());
                }
                if (item.containsKey("principal")) {
                    Object p = item.get("principal");
                    if (p instanceof Number) record.setPrincipal(((Number) p).doubleValue());
                }
                if (item.containsKey("shares")) {
                    Object s = item.get("shares");
                    if (s instanceof Number) record.setShares(((Number) s).doubleValue());
                }
                if (item.containsKey("profit")) {
                    Object p = item.get("profit");
                    if (p instanceof Number) record.setProfit(((Number) p).doubleValue());
                }
                funds.add(record);
            }
            ApiResponse<List<FundRecord>> result = new ApiResponse<>();
            result.setCode(apiResponse.getCode());
            result.setMessage(apiResponse.getMessage());
            result.setData(funds);
            return result;
        }
        return new ApiResponse<>();
    }

    public static ApiResponse<Map<String, Object>> getPersonalInvestStats() throws IOException {
        String response = get(ApiConfig.API_PERSONAL_INVEST_STATS);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getPersonalInvestTransfers(String filterDate, String filterProduct, String filterManager, String filterType) throws IOException {
        return getPersonalInvestTransfers(filterDate, filterProduct, filterManager, filterType, 1);
    }
    
    public static ApiResponse<Map<String, Object>> getPersonalInvestTransfers(String filterDate, String filterProduct, String filterManager, String filterType, int page) throws IOException {
        String url = ApiConfig.API_PERSONAL_INVEST_TRANSFERS;
        boolean firstParam = true;
        url += (firstParam ? "?" : "&") + "page=" + page;
        firstParam = false;
        if (filterDate != null && !filterDate.isEmpty()) {
            url += (firstParam ? "?" : "&") + "filter_date=" + filterDate;
            firstParam = false;
        }
        if (filterProduct != null && !filterProduct.isEmpty()) {
            url += (firstParam ? "?" : "&") + "filter_product=" + filterProduct;
            firstParam = false;
        }
        if (filterManager != null && !filterManager.isEmpty()) {
            url += (firstParam ? "?" : "&") + "filter_manager=" + filterManager;
            firstParam = false;
        }
        if (filterType != null && !filterType.isEmpty()) {
            url += (firstParam ? "?" : "&") + "filter_type=" + filterType;
        }
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Map<String, Object>> getMyFundAsset(int managerId, String date, String productId) throws IOException {
        String url = ApiConfig.API_MY_FUND_ASSET + "?id=" + managerId;
        if (date != null && !date.isEmpty()) {
            url += "&date=" + date;
        }
        if (productId != null && !productId.isEmpty()) {
            url += "&product_id=" + productId;
        }
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getInvestFundDetail(int managerId, String productId) throws IOException {
        String url = ApiConfig.API_INVEST_FUND_DETAIL + "?manager_id=" + managerId;
        if (productId != null && !productId.isEmpty()) {
            url += "&product_id=" + productId;
        }
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<List<Map<String, Object>>> getProducts() throws IOException {
        String response = get(ApiConfig.API_PRODUCTS);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Map<String, Object>> getTTradingNotes() throws IOException {
        String response = get(ApiConfig.API_T_TRADING_NOTES);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getFundDetail(int managerId, int assetPage, int transferPage) throws IOException {
        String url = ApiConfig.API_PERSONAL_INVEST_DETAIL + "?id=" + managerId;
        url += "&asset_page=" + assetPage;
        url += "&transfer_page=" + transferPage;
        
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> sendFriendRequest(int friendId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("friend_id", String.valueOf(friendId));
        String response = post(ApiConfig.API_SEND_FRIEND_REQUEST, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> friends(String action, int requestId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", action);
        params.put("request_id", String.valueOf(requestId));
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> confirmTransfer(int transferId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_id", String.valueOf(transferId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_CONFIRM_TRANSFER, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Object> rejectTransfer(int transferId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_id", String.valueOf(transferId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_REJECT_TRANSFER, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> cancelTransfer(int transferId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_id", String.valueOf(transferId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_CANCEL_TRANSFER, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> cancelDeleteRequest(int transferId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_id", String.valueOf(transferId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_CANCEL_DELETE_REQUEST, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> confirmDeleteTransfer(int transferId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("transfer_id", String.valueOf(transferId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_CONFIRM_DELETE_TRANSFER, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> confirmInvestorChange(int requestId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("request_id", String.valueOf(requestId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_CONFIRM_INVESTOR_CHANGE, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> rejectInvestorChange(int requestId, String secondPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("request_id", String.valueOf(requestId));
        params.put("second_password", secondPassword);
        String response = post(ApiConfig.API_REJECT_INVESTOR_CHANGE, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> updateProfile(String realName, String signature) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "update_profile");
        params.put("real_name", realName);
        if (signature != null) {
            params.put("signature", signature);
        }
        
        String response = post(ApiConfig.API_SETTINGS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> changePassword(String currentPassword, String newPassword, String confirmPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "change_password");
        params.put("current_password", currentPassword);
        params.put("new_password", newPassword);
        params.put("confirm_password", confirmPassword);
        
        String response = post(ApiConfig.API_SETTINGS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> setSecondPassword(String secondPassword, String confirmPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "set_second_password");
        params.put("second_password", secondPassword);
        params.put("confirm_second_password", confirmPassword);
        
        String response = post(ApiConfig.API_SETTINGS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> changeSecondPassword(String currentSecondPassword, String secondPassword, String confirmPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "change_second_password");
        params.put("current_second_password", currentSecondPassword);
        params.put("second_password", secondPassword);
        params.put("confirm_second_password", confirmPassword);
        
        String response = post(ApiConfig.API_SETTINGS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> submitFeedback(String title, String content, String type) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("title", title);
        params.put("content", content);
        params.put("type", type);
        
        String response = post(ApiConfig.API_FEEDBACK_SUBMIT, params);
        Type responseType = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, responseType);
    }
    
    public static ApiResponse<List<cn.zmvip.z888.model.Feedback>> getFeedbackList() throws IOException {
        String response = get(ApiConfig.API_FEEDBACK_LIST);
        Type type = new TypeToken<ApiResponse<List<cn.zmvip.z888.model.Feedback>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<cn.zmvip.z888.model.Feedback> getFeedbackDetail(int feedbackId) throws IOException {
        String response = get(ApiConfig.API_FEEDBACK_DETAIL + "?id=" + feedbackId);
        Type type = new TypeToken<ApiResponse<cn.zmvip.z888.model.Feedback>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> replyFeedback(int feedbackId, String reply, String status) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", String.valueOf(feedbackId));
        params.put("reply", reply);
        params.put("status", status);
        String response = post("/feedback/reply", params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> updateFeedbackStatus(int feedbackId, String status) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", String.valueOf(feedbackId));
        params.put("status", status);
        String response = post("/feedback/updateStatus", params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> closeFeedback(int feedbackId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", String.valueOf(feedbackId));
        String response = post("/feedback/close", params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> deleteFeedback(int feedbackId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("id", String.valueOf(feedbackId));
        String response = post("/feedback/delete", params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<AppVersion> getAppInfo() throws IOException {
        String response = get(ApiConfig.API_APP_INFO);
        android.util.Log.d("ApiService", "getAppInfo 原始响应: " + response);
        
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        ApiResponse<Map<String, Object>> apiResponse = gson.fromJson(response, type);
        
        if (apiResponse != null && apiResponse.isSuccess() && apiResponse.getData() != null) {
            Map<String, Object> data = apiResponse.getData();
            AppVersion appVersion = new AppVersion();
            
            if (data.containsKey("id")) {
                Object idObj = data.get("id");
                if (idObj instanceof Number) {
                    appVersion.setId(((Number) idObj).intValue());
                }
            }
            if (data.containsKey("version")) {
                appVersion.setVersion((String) data.get("version"));
            }
            if (data.containsKey("versionCode")) {
                Object versionCodeObj = data.get("versionCode");
                if (versionCodeObj instanceof Number) {
                    appVersion.setVersionCode(((Number) versionCodeObj).intValue());
                }
            }
            if (data.containsKey("updateContent")) {
                appVersion.setUpdateContent((String) data.get("updateContent"));
            }
            if (data.containsKey("filePath")) {
                appVersion.setFilePath((String) data.get("filePath"));
            }
            if (data.containsKey("originalName")) {
                appVersion.setOriginalName((String) data.get("originalName"));
            }
            if (data.containsKey("status")) {
                Object statusObj = data.get("status");
                if (statusObj instanceof Number) {
                    appVersion.setStatus(((Number) statusObj).intValue());
                }
            }
            if (data.containsKey("forceUpdate")) {
                Object forceUpdateObj = data.get("forceUpdate");
                if (forceUpdateObj instanceof Number) {
                    appVersion.setForceUpdate(((Number) forceUpdateObj).intValue());
                }
            }
            if (data.containsKey("createdAt")) {
                appVersion.setCreatedAt((String) data.get("createdAt"));
            }
            
            ApiResponse<AppVersion> result = new ApiResponse<>();
            result.setCode(apiResponse.getCode());
            result.setMessage(apiResponse.getMessage());
            result.setData(appVersion);
            return result;
        }
        
        return new ApiResponse<>();
    }
    
    public static ApiResponse<Object> addFriend(int friendId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "add_friend");
        params.put("friend_id", String.valueOf(friendId));
        
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> removeFriend(int friendId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "remove_friend");
        params.put("friend_id", String.valueOf(friendId));
        
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> acceptFriendRequest(int requestId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "accept_friend_request");
        params.put("request_id", String.valueOf(requestId));
        
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> rejectFriendRequest(int requestId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "reject_friend_request");
        params.put("request_id", String.valueOf(requestId));
        
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> sendVerifyCode(String account, String type) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("account", account);
        params.put("type", type);
        
        String response = post(ApiConfig.API_FORGOT_PASSWORD_SEND_CODE, params);
        Type typeToken = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, typeToken);
    }
    
    public static ApiResponse<Object> verifyCode(String code) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("code", code);
        
        String response = post(ApiConfig.API_FORGOT_PASSWORD_VERIFY_CODE, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> resetPassword(String newPassword, String confirmPassword) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("new_password", newPassword);
        params.put("confirm_password", confirmPassword);
        
        String response = post(ApiConfig.API_FORGOT_PASSWORD_RESET, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getMyDividends() throws IOException {
        String response = get(ApiConfig.BASE_URL + "/api/my-dividends");
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getSystemConfig() throws IOException {
        String response = get(ApiConfig.API_SYSTEM_CONFIG);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getProfitDetail() throws IOException {
        String response = get(ApiConfig.API_PROFIT_DETAIL);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> updateFriendRemark(int friendId, String remark) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("friend_id", String.valueOf(friendId));
        params.put("remark", remark);
        
        String response = post(ApiConfig.API_UPDATE_FRIEND_REMARK, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> setFriendMute(int friendId, int mute) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("friend_id", String.valueOf(friendId));
        params.put("mute", String.valueOf(mute));
        
        String response = post(ApiConfig.API_SET_FRIEND_MUTE, params);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getFriendMute(int friendId) throws IOException {
        String url = ApiConfig.API_GET_FRIEND_MUTE + "?friend_id=" + friendId;
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getMyInvestors() throws IOException {
        String response = get(ApiConfig.BASE_URL + "/api/my-investors");
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getInvestRecords() throws IOException {
        String response = get(ApiConfig.BASE_URL + "/api/invest-records");
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getHoldings() throws IOException {
        String response = get(ApiConfig.BASE_URL + "/api/holdings");
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getStockWatchlist() throws IOException {
        String response = get(ApiConfig.BASE_URL + ApiConfig.API_STOCK_WATCHLIST);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getStockHoldings() throws IOException {
        String response = get(ApiConfig.BASE_URL + ApiConfig.API_STOCK_HOLDINGS);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getStockTransactions() throws IOException {
        String response = get(ApiConfig.BASE_URL + ApiConfig.API_STOCK_TRANSACTIONS);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Map<String, Object>>> getIndices() throws IOException {
        String response = get(ApiConfig.BASE_URL + ApiConfig.API_INDICES);
        Type type = new TypeToken<ApiResponse<Map<String, Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> confirmQrLogin(String sessionId, int userId) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("session_id", sessionId);
        params.put("user_id", String.valueOf(userId));
        
        String response = post(ApiConfig.API_QR_LOGIN_CONFIRM, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> searchUser(String keyword) throws IOException {
        String url = ApiConfig.API_SEARCH_USER + "?keyword=" + java.net.URLEncoder.encode(keyword, "UTF-8");
        String response = get(url);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getUserInfo(int userId) throws IOException {
        String url = ApiConfig.BASE_URL + "/api/user-info?user_id=" + userId;
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Map<String, Object>> getUserInfoByUsername(String username) throws IOException {
        String url = ApiConfig.BASE_URL + "/api/user-info-by-username?username=" + username;
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> addFriend(int friendId, String verification) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("action", "add_friend");
        params.put("friend_id", String.valueOf(friendId));
        if (verification != null && !verification.isEmpty()) {
            params.put("verification", verification);
        }
        
        String response = post(ApiConfig.API_FRIENDS, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> checkFriendStatus(int userId) throws IOException {
        String url = ApiConfig.BASE_URL + "/api/check-friend-status?user_id=" + userId;
        String response = get(url);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<List<Map<String, Object>>> getManagerProducts(int managerId, String transferType) throws IOException {
        String url = ApiConfig.BASE_URL + ApiConfig.API_MANAGER_PRODUCTS + "?manager_id=" + managerId;
        if (transferType != null && !transferType.isEmpty()) {
            url += "&transfer_type=" + transferType;
        }
        String response = get(url);
        Type type = new TypeToken<ApiResponse<List<Map<String, Object>>>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> editInvestor(int investorRelId, double shareRatio, String startDate, String notes, String password) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("investor_rel_id", String.valueOf(investorRelId));
        params.put("share_ratio", String.valueOf(shareRatio));
        params.put("start_date", startDate);
        params.put("notes", notes);
        params.put("password", password);
        
        String response = post(ApiConfig.API_EDIT_INVESTOR, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Object> cancelEditRequest(int requestId, String password) throws IOException {
        Map<String, String> params = new HashMap<>();
        params.put("request_id", String.valueOf(requestId));
        params.put("password", password);
        
        String response = post(ApiConfig.API_CANCEL_EDIT_REQUEST, params);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Map<String, Object>> getHelpDocs(int categoryId) throws IOException {
        String url = ApiConfig.BASE_URL + "/api/help/docs";
        if (categoryId > 0) url += "?category_id=" + categoryId;
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }

    public static ApiResponse<Object> getDonateInfo() throws IOException {
        String url = ApiConfig.BASE_URL + "/api/donate/info";
        String response = get(url);
        Type type = new TypeToken<ApiResponse<Object>>(){}.getType();
        return gson.fromJson(response, type);
    }
    
    public static ApiResponse<Map<String, Object>> getMyFundTransfers(String filterDate, String filterProduct, String filterInvestor, String filterType, int page) throws IOException {
        StringBuilder url = new StringBuilder(ApiConfig.BASE_URL + "/api/my-fund-transfers?page=" + page);
        if (filterDate != null && !filterDate.isEmpty()) url.append("&filter_date=").append(filterDate);
        if (filterProduct != null && !filterProduct.isEmpty()) url.append("&filter_product=").append(filterProduct);
        if (filterInvestor != null && !filterInvestor.isEmpty()) url.append("&filter_investor=").append(filterInvestor);
        if (filterType != null && !filterType.isEmpty()) url.append("&filter_type=").append(filterType);
        String response = get(url.toString());
        Type type = new TypeToken<ApiResponse<Map<String, Object>>>(){}.getType();
        return gson.fromJson(response, type);
    }
}
