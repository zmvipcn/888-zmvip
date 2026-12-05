package cn.zmvip.z888.utils;

import android.content.Context;
import android.content.SharedPreferences;
import android.text.TextUtils;
import android.util.Log;

import org.json.JSONArray;
import org.json.JSONObject;

import cn.zmvip.z888.ZMVIPApplication;

public class PreferenceManager {
    
    private static final String TAG = "PreferenceManager";
    private static final String PREF_NAME = "zmvip_888_prefs";
    private static SharedPreferences preferences;
    
    public static void init(Context context) {
        try {
            if (context != null) {
                preferences = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
                Log.d(TAG, "PreferenceManager 初始化成功");
            } else {
                Log.e(TAG, "PreferenceManager 初始化失败：context为null");
            }
        } catch (Exception e) {
            Log.e(TAG, "PreferenceManager 初始化异常", e);
        }
    }
    
    private static SharedPreferences getPreferences() {
        if (preferences == null) {
            Log.e(TAG, "preferences未初始化，尝试重新初始化");
            try {
                Context context = ZMVIPApplication.getContext();
                if (context != null) {
                    preferences = context.getSharedPreferences(PREF_NAME, Context.MODE_PRIVATE);
                }
            } catch (Exception e) {
                Log.e(TAG, "重新初始化preferences失败", e);
            }
        }
        return preferences;
    }
    
    public static void setUserId(int userId) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putInt("user_id", userId).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setUserId失败", e);
        }
    }
    
    public static int getUserId() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getInt("user_id", 0);
            }
        } catch (Exception e) {
            Log.e(TAG, "getUserId失败", e);
        }
        return 0;
    }
    
    public static void setUsername(String username) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("username", username).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setUsername失败", e);
        }
    }
    
    public static String getUsername() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("username", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getUsername失败", e);
        }
        return "";
    }
    
    public static void setRealName(String realName) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("real_name", realName).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setRealName失败", e);
        }
    }
    
    public static String getRealName() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("real_name", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getRealName失败", e);
        }
        return "";
    }
    
    public static void setUserRole(String role) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("user_role", role).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setUserRole失败", e);
        }
    }
    
    public static String getUserRole() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("user_role", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getUserRole失败", e);
        }
        return "";
    }
    
    public static void setAvatar(String avatar) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("avatar", avatar).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setAvatar失败", e);
        }
    }
    
    public static String getAvatar() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("avatar", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getAvatar失败", e);
        }
        return "";
    }
    
    public static void setSignature(String signature) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("signature", signature).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setSignature失败", e);
        }
    }
    
    public static String getSignature() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("signature", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getSignature失败", e);
        }
        return "";
    }
    
    public static void setSessionId(String sessionId) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("session_id", sessionId).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setSessionId失败", e);
        }
    }
    
    public static String getSessionId() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("session_id", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getSessionId失败", e);
        }
        return "";
    }
    
    public static void setCsrfToken(String csrfToken) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("csrf_token", csrfToken).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setCsrfToken失败", e);
        }
    }
    
    public static String getCsrfToken() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("csrf_token", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getCsrfToken失败", e);
        }
        return "";
    }
    
    public static void setRememberPassword(boolean remember) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putBoolean("remember_password", remember).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setRememberPassword失败", e);
        }
    }
    
    public static boolean isRememberPassword() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getBoolean("remember_password", false);
            }
        } catch (Exception e) {
            Log.e(TAG, "isRememberPassword失败", e);
        }
        return false;
    }
    
    public static void setSavedUsername(String username) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("saved_username", username).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setSavedUsername失败", e);
        }
    }
    
    public static String getSavedUsername() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("saved_username", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getSavedUsername失败", e);
        }
        return "";
    }
    
    public static void setSavedPassword(String password) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("saved_password", password).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setSavedPassword失败", e);
        }
    }
    
    public static String getSavedPassword() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("saved_password", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getSavedPassword失败", e);
        }
        return "";
    }
    
    public static void setHomeTab(String tab) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("home_tab", tab).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setHomeTab失败", e);
        }
    }
    
    public static String getHomeTab() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("home_tab", "mine");
            }
        } catch (Exception e) {
            Log.e(TAG, "getHomeTab失败", e);
        }
        return "mine";
    }
    
    public static void clearUserData() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit()
                        .remove("user_id")
                        .remove("username")
                        .remove("real_name")
                        .remove("user_role")
                        .remove("avatar")
                        .remove("signature")
                        .remove("session_id")
                        .remove("csrf_token")
                        .apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "clearUserData失败", e);
        }
    }

    public static void clearAuthData() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit()
                        .remove("auth_token")
                        .remove("session_id")
                        .remove("csrf_token")
                        .remove("logged_in")
                        .apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "clearAuthData失败", e);
        }
    }
    
    public static boolean isAdmin() {
        try {
            return "admin".equals(getUserRole());
        } catch (Exception e) {
            Log.e(TAG, "isAdmin失败", e);
        }
        return false;
    }
    
    public static void setToken(String token) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("auth_token", token).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setToken失败", e);
        }
    }
    
    public static String getToken() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("auth_token", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getToken失败", e);
        }
        return "";
    }
    
    public static void setLoggedIn(boolean loggedIn) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putBoolean("logged_in", loggedIn).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setLoggedIn失败", e);
        }
    }
    
    public static boolean isLoggedIn() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getBoolean("logged_in", false) || getUserId() > 0;
            }
        } catch (Exception e) {
            Log.e(TAG, "isLoggedIn失败", e);
        }
        return false;
    }
    
    public static void clearSavedCredentials() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit()
                        .remove("saved_username")
                        .remove("saved_password")
                        .apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "clearSavedCredentials失败", e);
        }
    }
    
    public static void setPermissionRequested(boolean requested) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putBoolean("permission_requested", requested).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setPermissionRequested失败", e);
        }
    }
    
    public static boolean isPermissionRequested() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getBoolean("permission_requested", false);
            }
        } catch (Exception e) {
            Log.e(TAG, "isPermissionRequested失败", e);
        }
        return false;
    }
    
    public static void setScreenOrientation(String orientation) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("screen_orientation", orientation).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setScreenOrientation失败", e);
        }
    }
    
    public static String getScreenOrientation() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("screen_orientation", "auto");
            }
        } catch (Exception e) {
            Log.e(TAG, "getScreenOrientation失败", e);
        }
        return "auto";
    }
    
    public static void setIgnoredVersion(String version) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString("ignored_version", version).apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "setIgnoredVersion失败", e);
        }
    }
    
    public static String getIgnoredVersion() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                return prefs.getString("ignored_version", "");
            }
        } catch (Exception e) {
            Log.e(TAG, "getIgnoredVersion失败", e);
        }
        return "";
    }
    
    public static boolean isVersionIgnored(String version) {
        try {
            String ignoredVersion = getIgnoredVersion();
            return ignoredVersion != null && ignoredVersion.equals(version);
        } catch (Exception e) {
            Log.e(TAG, "isVersionIgnored失败", e);
            return false;
        }
    }

    private static final String KEY_ACCOUNT_LIST = "account_list";

    public static void saveCurrentAccount() {
        try {
            int userId = getUserId();
            String username = getUsername();
            if (userId <= 0 || TextUtils.isEmpty(username)) return;

            SharedPreferences prefs = getPreferences();
            if (prefs == null) return;

            String savedPassword = prefs.getString("saved_password", "");

            String jsonStr = prefs.getString(KEY_ACCOUNT_LIST, "[]");
            JSONArray accounts = new JSONArray(jsonStr);

            boolean found = false;
            for (int i = 0; i < accounts.length(); i++) {
                JSONObject acc = accounts.getJSONObject(i);
                if (acc.optInt("user_id") == userId) {
                    acc.put("username", username);
                    acc.put("logged_in", true);
                    acc.put("saved_at", System.currentTimeMillis());
                    if (!TextUtils.isEmpty(savedPassword)) {
                        acc.put("password", savedPassword);
                    }
                    found = true;
                    break;
                }
            }

            if (!found) {
                JSONObject newAcc = new JSONObject();
                newAcc.put("user_id", userId);
                newAcc.put("username", username);
                newAcc.put("logged_in", true);
                newAcc.put("saved_at", System.currentTimeMillis());
                if (!TextUtils.isEmpty(savedPassword)) {
                    newAcc.put("password", savedPassword);
                }
                accounts.put(newAcc);
            }

            prefs.edit().putString(KEY_ACCOUNT_LIST, accounts.toString()).apply();
        } catch (Exception e) {
            Log.e(TAG, "saveCurrentAccount失败", e);
        }
    }

    public static void markAccountLoggedOut(int userId) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs == null) return;

            String jsonStr = prefs.getString(KEY_ACCOUNT_LIST, "[]");
            JSONArray accounts = new JSONArray(jsonStr);

            for (int i = 0; i < accounts.length(); i++) {
                JSONObject acc = accounts.getJSONObject(i);
                if (acc.optInt("user_id") == userId) {
                    acc.put("logged_in", false);
                    break;
                }
            }

            prefs.edit().putString(KEY_ACCOUNT_LIST, accounts.toString()).apply();
        } catch (Exception e) {
            Log.e(TAG, "markAccountLoggedOut失败", e);
        }
    }

    public static JSONArray getAccountList() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                String jsonStr = prefs.getString(KEY_ACCOUNT_LIST, "[]");
                return new JSONArray(jsonStr);
            }
        } catch (Exception e) {
            Log.e(TAG, "getAccountList失败", e);
        }
        return new JSONArray();
    }

    public static void removeAccount(int userId) {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs == null) return;

            String jsonStr = prefs.getString(KEY_ACCOUNT_LIST, "[]");
            JSONArray accounts = new JSONArray(jsonStr);

            JSONArray newAccounts = new JSONArray();
            for (int i = 0; i < accounts.length(); i++) {
                JSONObject acc = accounts.getJSONObject(i);
                if (acc.optInt("user_id") != userId) {
                    newAccounts.put(acc);
                }
            }

            prefs.edit().putString(KEY_ACCOUNT_LIST, newAccounts.toString()).apply();
        } catch (Exception e) {
            Log.e(TAG, "removeAccount失败", e);
        }
    }

    public static void clearAllAccounts() {
        try {
            SharedPreferences prefs = getPreferences();
            if (prefs != null) {
                prefs.edit().putString(KEY_ACCOUNT_LIST, "[]").apply();
            }
        } catch (Exception e) {
            Log.e(TAG, "clearAllAccounts失败", e);
        }
    }

    public static void switchToAccount(int targetUserId, String targetUsername) {
        try {
            setUserId(targetUserId);
            setUsername(targetUsername);
            setLoggedIn(true);
        } catch (Exception e) {
            Log.e(TAG, "switchToAccount失败", e);
        }
    }

    public static String getAccountPassword(int targetUserId) {
        try {
            JSONArray accounts = getAccountList();
            for (int i = 0; i < accounts.length(); i++) {
                JSONObject acc = accounts.getJSONObject(i);
                if (acc.optInt("user_id") == targetUserId) {
                    return acc.optString("password", "");
                }
            }
        } catch (Exception e) {
            Log.e(TAG, "getAccountPassword失败", e);
        }
        return "";
    }
}
