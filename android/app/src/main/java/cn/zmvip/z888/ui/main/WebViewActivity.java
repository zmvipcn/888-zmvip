package cn.zmvip.z888.ui.main;

import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.view.KeyEvent;
import android.view.Menu;
import android.view.MenuItem;
import android.view.View;
import android.webkit.CookieManager;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.ImageView;
import android.widget.PopupMenu;
import android.widget.ProgressBar;
import android.widget.TextView;
import android.widget.Toast;


import cn.zmvip.z888.BaseActivity;
import cn.zmvip.z888.R;
import cn.zmvip.z888.api.PersistentCookieJar;

public class WebViewActivity extends BaseActivity {
    
    private WebView webView;
    private ProgressBar progressBar;
    private ImageView ivClose;
    private ImageView ivMore;
    private TextView tvTitle;
    private String currentUrl;
    
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        
        try {
            setContentView(R.layout.activity_webview);
            
            String title = getIntent().getStringExtra("title");
            String url = getIntent().getStringExtra("url");
            currentUrl = url;
            
            android.util.Log.d("WebViewActivity", "标题: " + title + ", URL: " + url);
            
            initViews();
            
            if (tvTitle != null && title != null) {
                tvTitle.setText(title);
            }
            
            if (ivClose != null) {
                ivClose.setOnClickListener(v -> finish());
            }
            
            if (ivMore != null) {
                ivMore.setOnClickListener(v -> showMoreMenu());
            }
            
            setupWebView(url);
        } catch (Exception e) {
            android.util.Log.e("WebViewActivity", "初始化失败", e);
            Toast.makeText(this, "页面加载失败: " + e.getMessage(), Toast.LENGTH_LONG).show();
            finish();
        }
    }
    
    private void initViews() {
        webView = findViewById(R.id.webView);
        progressBar = findViewById(R.id.progressBar);
        ivClose = findViewById(R.id.ivClose);
        ivMore = findViewById(R.id.ivMore);
        tvTitle = findViewById(R.id.tvTitle);
    }
    
    private void showMoreMenu() {
        PopupMenu popup = new PopupMenu(this, ivMore);
        popup.getMenu().add(0, 1, 0, "复制链接");
        popup.getMenu().add(0, 2, 1, "在浏览器中打开");
        popup.getMenu().add(0, 3, 2, "刷新页面");
        
        popup.setOnMenuItemClickListener(item -> {
            int itemId = item.getItemId();
            if (itemId == 1) {
                copyUrl();
            } else if (itemId == 2) {
                openInBrowser();
            } else if (itemId == 3) {
                refreshPage();
            }
            return true;
        });
        
        popup.show();
    }
    
    private void copyUrl() {
        try {
            ClipboardManager clipboard = (ClipboardManager) getSystemService(Context.CLIPBOARD_SERVICE);
            ClipData clip = ClipData.newPlainText("URL", webView.getUrl());
            if (clipboard != null) {
                clipboard.setPrimaryClip(clip);
                Toast.makeText(this, "链接已复制", Toast.LENGTH_SHORT).show();
            }
        } catch (Exception e) {
            Toast.makeText(this, "复制失败: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
    }
    
    private void openInBrowser() {
        try {
            Intent intent = new Intent(Intent.ACTION_VIEW, Uri.parse(webView.getUrl()));
            startActivity(intent);
        } catch (Exception e) {
            Toast.makeText(this, "打开失败: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
    }
    
    private void refreshPage() {
        try {
            webView.reload();
            Toast.makeText(this, "页面已刷新", Toast.LENGTH_SHORT).show();
        } catch (Exception e) {
            Toast.makeText(this, "刷新失败: " + e.getMessage(), Toast.LENGTH_SHORT).show();
        }
    }
    
    private void setupWebView(String url) {
        try {
            WebSettings settings = webView.getSettings();
            settings.setJavaScriptEnabled(true);
            settings.setSupportZoom(true);
            settings.setBuiltInZoomControls(true);
            settings.setDisplayZoomControls(false);
            settings.setCacheMode(WebSettings.LOAD_DEFAULT);
            settings.setDomStorageEnabled(true);
            settings.setDatabaseEnabled(true);
            settings.setUseWideViewPort(true);
            settings.setLoadWithOverviewMode(true);
            
            CookieManager cookieManager = CookieManager.getInstance();
            cookieManager.setAcceptCookie(true);
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
                cookieManager.setAcceptThirdPartyCookies(webView, true);
            }
            
            String cookieString = PersistentCookieJar.getCookieStringForUrl(url);
            if (!cookieString.isEmpty()) {
                android.util.Log.d("WebViewActivity", "设置 Cookie: " + cookieString);
                String domain = Uri.parse(url).getHost();
                if (domain != null) {
                    String[] cookies = cookieString.split("; ");
                    for (String cookie : cookies) {
                        cookieManager.setCookie(domain, cookie);
                    }
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.LOLLIPOP) {
                        cookieManager.flush();
                    }
                }
            }
            
            webView.setWebViewClient(new WebViewClient() {
                @Override
                public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                    view.loadUrl(request.getUrl().toString());
                    return true;
                }
                
                @Override
                public void onReceivedError(WebView view, int errorCode, String description, String failingUrl) {
                    android.util.Log.e("WebViewActivity", "加载错误: " + errorCode + ", " + description);
                    Toast.makeText(WebViewActivity.this, "加载失败: " + description, Toast.LENGTH_LONG).show();
                }
            });
            
            webView.setWebChromeClient(new WebChromeClient() {
                @Override
                public void onProgressChanged(WebView view, int newProgress) {
                    if (newProgress == 100) {
                        progressBar.setVisibility(View.GONE);
                    } else {
                        progressBar.setVisibility(View.VISIBLE);
                        progressBar.setProgress(newProgress);
                    }
                }
            });
            
            if (url != null && !url.isEmpty()) {
                android.util.Log.d("WebViewActivity", "开始加载: " + url);
                webView.loadUrl(url);
            } else {
                Toast.makeText(this, "URL 无效", Toast.LENGTH_SHORT).show();
                finish();
            }
        } catch (Exception e) {
            android.util.Log.e("WebViewActivity", "设置 WebView 失败", e);
            Toast.makeText(this, "初始化失败: " + e.getMessage(), Toast.LENGTH_LONG).show();
            finish();
        }
    }
    
    @Override
    public boolean onKeyDown(int keyCode, KeyEvent event) {
        if (keyCode == KeyEvent.KEYCODE_BACK && webView.canGoBack()) {
            webView.goBack();
            return true;
        }
        return super.onKeyDown(keyCode, event);
    }
    
    @Override
    protected void onDestroy() {
        if (webView != null) {
            webView.destroy();
        }
        super.onDestroy();
    }
}