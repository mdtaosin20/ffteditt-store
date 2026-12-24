package store.ffteditt.pahara;

import android.app.Activity;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.ProgressBar;
import android.widget.TextView;

import org.json.JSONObject;

/** 🔌 Connect the app to a website: the website address + the connect link (or only the key). */
public class ConnectActivity extends Activity {
    private EditText site, key;
    private Button go;
    private ProgressBar wait;
    private TextView msg;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        setContentView(R.layout.connect);
        site = findViewById(R.id.site);
        key = findViewById(R.id.key);
        go = findViewById(R.id.go);
        wait = findViewById(R.id.wait);
        msg = findViewById(R.id.msg);
        String old = Store.site(this);
        site.setText(old.isEmpty() ? "https://ffteditt.store" : old);

        findViewById(R.id.paste).setOnClickListener(new View.OnClickListener() {
            @Override public void onClick(View v) { paste(); }
        });
        go.setOnClickListener(new View.OnClickListener() {
            @Override public void onClick(View v) { connect(); }
        });
        fromLink(getIntent());
    }

    @Override
    protected void onNewIntent(Intent i) {
        super.onNewIntent(i);
        fromLink(i);
    }

    /** Opened from “📲 APK অ্যাপে কানেক্ট করো” on the admin page: fftpahara://connect?site=…&t=… */
    private void fromLink(Intent i) {
        Uri u = i == null ? null : i.getData();
        if (u == null || !"fftpahara".equals(u.getScheme())) return;
        String s = u.getQueryParameter("site"), t = u.getQueryParameter("t");
        if (s != null) site.setText(s);
        if (t != null) key.setText(t);
        connect();
    }

    private void paste() {
        ClipboardManager cm = (ClipboardManager) getSystemService(Context.CLIPBOARD_SERVICE);
        ClipData d = cm == null ? null : cm.getPrimaryClip();
        if (d == null || d.getItemCount() == 0 || d.getItemAt(0).getText() == null) { say("📋 ক্লিপবোর্ডে কিছু নেই — আগে অ্যাডমিন প্যানেল থেকে লিংক কপি করো।"); return; }
        String text = d.getItemAt(0).getText().toString().trim();
        key.setText(text);
        String s = Store.findSite(text);
        if (!s.isEmpty()) site.setText(s);   // a full link also fills the website
        say("");
    }

    private void connect() {
        String raw = key.getText().toString();
        final String k = Store.findKey(raw);
        String s = Store.findSite(raw);
        final String st = s.isEmpty() ? Store.cleanSite(site.getText().toString()) : s;
        if (st.isEmpty()) { say("🌐 ওয়েবসাইটের ঠিকানা লেখো (যেমন https://ffteditt.store)"); return; }
        if (k.isEmpty()) { say("🔑 কানেক্ট লিংক বা key পেস্ট করো"); return; }
        if (!st.startsWith("https://")) { say("🔒 ঠিকানা https:// দিয়ে হতে হবে"); return; }
        site.setText(st);
        busy(true);
        say("⏳ ওয়েবসাইটের সাথে মিলিয়ে দেখছি…");
        new Thread(new Runnable() {
            @Override public void run() {
                String err = null;
                try {
                    JSONObject j = new JSONObject(Net.get(st + "/api/pahara.php?do=ev&since=0&k=" + k, 15000));
                    if (!j.optBoolean("ok")) err = "⚠️ ওয়েবসাইট ঠিক উত্তর দিল না — ঠিকানা ঠিক আছে তো?";
                } catch (Net.KeyError e) {
                    err = "🔑 key মিলছে না — অ্যাডমিন প্যানেল থেকে লিংকটা আবার কপি করো।";
                } catch (Exception e) {
                    err = "📡 ওয়েবসাইটে পৌঁছানো গেল না — ঠিকানা আর ইন্টারনেট দেখো।";
                }
                final String fe = err;
                runOnUiThread(new Runnable() {
                    @Override public void run() { done(st, k, fe); }
                });
            }
        }).start();
    }

    private void done(String st, String k, String err) {
        busy(false);
        if (err != null) { say(err); return; }
        Watch.cancel(this);
        Store.save(this, st, k);
        Watch.schedule(this, 1000);
        startActivity(new Intent(this, MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_NEW_TASK).putExtra("fresh", true));
        finish();
    }

    private void busy(boolean on) {
        go.setEnabled(!on);
        go.setAlpha(on ? 0.5f : 1f);
        wait.setVisibility(on ? View.VISIBLE : View.GONE);
    }

    private void say(String s) { msg.setText(s); }
}
