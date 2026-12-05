package cn.zmvip.z888.api;

import java.util.concurrent.TimeUnit;

import cn.zmvip.z888.BuildConfig;
import okhttp3.OkHttpClient;
import okhttp3.logging.HttpLoggingInterceptor;

public class ApiClient {
    
    private static OkHttpClient okHttpClient;
    private static PersistentCookieJar cookieJar;
    private static final Object lock = new Object();
    
    public static void init() {
        if (okHttpClient == null) {
            synchronized (lock) {
                if (okHttpClient == null) {
                    HttpLoggingInterceptor loggingInterceptor = new HttpLoggingInterceptor();
                    loggingInterceptor.setLevel(BuildConfig.DEBUG
                            ? HttpLoggingInterceptor.Level.BASIC
                            : HttpLoggingInterceptor.Level.NONE);
                    
                    cookieJar = new PersistentCookieJar();
                    okHttpClient = new OkHttpClient.Builder()
                            .connectTimeout(30, TimeUnit.SECONDS)
                            .readTimeout(30, TimeUnit.SECONDS)
                            .writeTimeout(30, TimeUnit.SECONDS)
                            .cookieJar(cookieJar)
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

    public static void clearCookies() {
        if (cookieJar != null) {
            cookieJar.clear();
        }
    }
}
