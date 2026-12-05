package cn.zmvip.z888.api;

import java.util.ArrayList;
import java.util.HashMap;
import java.util.Iterator;
import java.util.List;
import java.util.Map;

import okhttp3.Cookie;
import okhttp3.CookieJar;
import okhttp3.HttpUrl;

public class NonPersistentCookieJar implements CookieJar {
    
    private final Map<String, List<Cookie>> cookieStore = new HashMap<>();
    
    @Override
    public void saveFromResponse(HttpUrl url, List<Cookie> cookies) {
        android.util.Log.d("CookieJar", "保存 Cookie - URL: " + url + ", Cookie 数量: " + cookies.size());
        for (Cookie cookie : cookies) {
            android.util.Log.d("CookieJar", "  Cookie: " + cookie.name() + "=" + cookie.value());
        }
        
        List<Cookie> existingCookies = cookieStore.get(url.host());
        if (existingCookies == null) {
            existingCookies = new ArrayList<>();
            cookieStore.put(url.host(), existingCookies);
        }
        
        for (Cookie newCookie : cookies) {
            Iterator<Cookie> iterator = existingCookies.iterator();
            while (iterator.hasNext()) {
                Cookie existingCookie = iterator.next();
                if (existingCookie.name().equals(newCookie.name())) {
                    iterator.remove();
                    break;
                }
            }
            existingCookies.add(newCookie);
        }
    }
    
    @Override
    public List<Cookie> loadForRequest(HttpUrl url) {
        List<Cookie> cookies = cookieStore.get(url.host());
        if (cookies == null) {
            android.util.Log.d("CookieJar", "加载 Cookie - URL: " + url + ", 无 Cookie");
            return new ArrayList<>();
        }
        
        List<Cookie> validCookies = new ArrayList<>();
        Iterator<Cookie> iterator = cookies.iterator();
        while (iterator.hasNext()) {
            Cookie cookie = iterator.next();
            if (cookie.expiresAt() < System.currentTimeMillis()) {
                iterator.remove();
            } else {
                validCookies.add(cookie);
            }
        }
        
        android.util.Log.d("CookieJar", "加载 Cookie - URL: " + url + ", Cookie 数量: " + validCookies.size());
        for (Cookie cookie : validCookies) {
            android.util.Log.d("CookieJar", "  Cookie: " + cookie.name() + "=" + cookie.value());
        }
        
        return validCookies;
    }
}
