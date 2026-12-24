package store.ffteditt.pahara;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.DialogInterface;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.PowerManager;
import android.provider.Settings;
import android.webkit.JavascriptInterface;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;

/** 🛡️ The app: shows the website's watchman page and keeps the minute-by-minute watch running. */
public class MainActivity extends Activity {
    private WebView web;

    @SuppressLint({"SetJavaScriptEnabled", "AddJavascriptInterface"})
    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        if (!Store.connected(this)) { openConnect(); return; }
        Watch.channels(this);

        web = new WebView(this);
        web.setBackgroundColor(Color.parseColor("#0b1229"));
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setUserAgentString(s.getUserAgentString() + " FFT-Pahara-Android/1.0");
        web.addJavascriptInterface(new Bridge(), "PaharaNative");
        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
                Uri u = r.getUrl();
                if (Store.site(MainActivity.this).equals(Store.cleanSite(u.toString())) && u.getPath() != null && u.getPath().startsWith("/pahara/")) return false;
                try { startActivity(new Intent(Intent.ACTION_VIEW, u)); } catch (Exception ignored) { }   // other pages open in the browser
                return true;
            }

            @Override
            public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                if (r.isForMainFrame()) offline();
            }
        });
        setContentView(web);
        open();

        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.POST_NOTIFICATIONS}, 7);
        } else {
            askBattery();
        }
    }

    @Override
    public void onRequestPermissionsResult(int code, String[] perms, int[] res) {
        super.onRequestPermissionsResult(code, perms, res);
        askBattery();
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (Store.connected(this)) Watch.schedule(this, 1500);   // the watch keeps going (also restarts it if the phone stopped it)
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        if (web != null && i.getBooleanExtra("fresh", false)) open();
    }

    @Override
    public void onBackPressed() {
        if (web != null && web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    private void open() {
        web.loadUrl(Store.site(this) + "/pahara/#t=" + Store.key(this));
    }

    private void offline() {
        String html = "<html><body style='background:#0b1229;color:#e8ecf8;font-family:sans-serif;text-align:center;padding:60px 24px'>"
                + "<div style='font-size:56px'>📡</div><h2>ওয়েবসাইটে পৌঁছানো যাচ্ছে না</h2>"
                + "<p style='color:#9aa6c8'>ইন্টারনেট দেখো। পাহারা পেছনে চলতেই থাকবে — সাইট বন্ধ হলে নোটিফিকেশন আসবে।</p>"
                + "<button onclick='PaharaNative.reload()' style='margin-top:20px;padding:14px 28px;border:0;border-radius:12px;background:#3ddc97;font-size:16px'>🔄 আবার চেষ্টা</button>"
                + "</body></html>";
        web.loadDataWithBaseURL(null, html, "text/html", "utf-8", null);
    }

    private void openConnect() {
        startActivity(new Intent(this, ConnectActivity.class));
        finish();
    }

    /** 🔋 Asked once: lets the watch run every minute even when the phone is asleep. */
    private void askBattery() {
        if (Store.p(this).getBoolean("askedBattery", false)) return;
        Store.p(this).edit().putBoolean("askedBattery", true).apply();
        if (batteryFree()) return;
        new AlertDialog.Builder(this)
                .setTitle("🔋 ব্যাটারি সেটিং")
                .setMessage("ফোন ঘুমিয়ে থাকলেও প্রতি মিনিটে পাহারা দিতে পরের পেজে “Allow” চাপো। এতে ব্যাটারি খুব সামান্য খরচ হয়।")
                .setPositiveButton("ঠিক আছে", new DialogInterface.OnClickListener() {
                    @Override public void onClick(DialogInterface d, int w) { batteryPage(); }
                })
                .setNegativeButton("পরে", null)
                .show();
    }

    private boolean batteryFree() {
        PowerManager pm = (PowerManager) getSystemService(POWER_SERVICE);
        return pm != null && pm.isIgnoringBatteryOptimizations(getPackageName());
    }

    @SuppressLint("BatteryLife")
    private void batteryPage() {
        try {
            startActivity(new Intent(Settings.ACTION_REQUEST_IGNORE_BATTERY_OPTIMIZATIONS, Uri.parse("package:" + getPackageName())));
        } catch (Exception e) {
            try { startActivity(new Intent(Settings.ACTION_IGNORE_BATTERY_OPTIMIZATION_SETTINGS)); } catch (Exception ignored) { }
        }
    }

    private void notifPage() {
        Intent i;
        if (Build.VERSION.SDK_INT >= 26) i = new Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS).putExtra(Settings.EXTRA_APP_PACKAGE, getPackageName());
        else i = new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:" + getPackageName()));
        try { startActivity(i); } catch (Exception ignored) { }
    }

    private void settingsMenu() {
        String[] items = {
                "🔔 নোটিফিকেশনের সেটিং",
                batteryFree() ? "🔋 ব্যাটারি: ✅ ঠিক আছে" : "🔋 ব্যাটারি: প্রতি মিনিটে পাহারা চালু করো",
                "🔌 অন্য ওয়েবসাইট / নতুন key দিয়ে কানেক্ট",
        };
        new AlertDialog.Builder(this)
                .setTitle("⚙️ অ্যাপের সেটিং")
                .setItems(items, new DialogInterface.OnClickListener() {
                    @Override public void onClick(DialogInterface d, int w) {
                        if (w == 0) notifPage();
                        else if (w == 1) batteryPage();
                        else startActivity(new Intent(MainActivity.this, ConnectActivity.class));
                    }
                })
                .show();
    }

    /** Buttons on the web page that talk to the app (window.PaharaNative). */
    private final class Bridge {
        @JavascriptInterface
        public void settings() {
            runOnUiThread(new Runnable() { @Override public void run() { settingsMenu(); } });
        }

        @JavascriptInterface
        public void disconnect() {
            runOnUiThread(new Runnable() {
                @Override public void run() {
                    Watch.cancel(MainActivity.this);
                    Store.clear(MainActivity.this);
                    openConnect();
                }
            });
        }

        @JavascriptInterface
        public void reload() {
            runOnUiThread(new Runnable() { @Override public void run() { open(); } });
        }

        @JavascriptInterface
        public String version() { return "1.0"; }
    }
}
