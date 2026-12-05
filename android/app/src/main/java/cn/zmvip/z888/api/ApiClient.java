package cn.zmvip.z888.api;

import java.io.IOException;
import java.util.concurrent.TimeUnit;

import okhttp3.CookieJar;
import okhttp3.OkHttpClient;
import okhttp3.logging.HttpLoggingInterceptor;

public class ApiClient {
    
    private static OkHttpClient okHttpClient;
    private static final Object lock = new Object();
    
    public static void init() {
        if (okHttpClient == null) {
            synchronized (lock) {
                if (okHttpClient == null) {
                    HttpLoggingInterceptor loggingInterceptor = new HttpLoggingInterceptor();
                    loggingInterceptor.setLevel(HttpLoggingInterceptor.Level.BODY);
                    
                    okHttpClient = new OkHttpClient.Builder()
                            .connectTimeout(30, TimeUnit.SECONDS)
                            .readTimeout(30, TimeUnit.SECONDS)
                            .writeTimeout(30, TimeUnit.SECONDS)
                            .cookieJar(new PersistentCookieJar())
                            .addInterceptor(loggingInterceptor)
                            .build();
                }
            }
        }
    }
    
    public static OkHttpClient getClient() {
        if (okHttpClient == null) {
            init();
        }
        return okHttpClient;
    }
}
