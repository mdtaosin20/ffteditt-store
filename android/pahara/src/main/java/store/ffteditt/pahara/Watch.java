package store.ffteditt.pahara;

import android.app.AlarmManager;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.os.Build;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * ⏰ Every minute: asks the website for new alerts and shows them as notifications.
 * Works with the app closed and the phone asleep (an alarm wakes it). If the website does not answer
 * 5 times in a row while the phone's internet works, it says “site down” — and “site back” when it answers again.
 */
public class Watch extends BroadcastReceiver {
    static final String CH_ALERT = "alert";
    static final String CH_INFO = "info";
    private static final long EVERY = 60_000L;

    static void schedule(Context c, long delayMs) {
        AlarmManager am = (AlarmManager) c.getSystemService(Context.ALARM_SERVICE);
        if (am == null) return;
        long at = System.currentTimeMillis() + delayMs;
        PendingIntent pi = pending(c);
        boolean exact = Build.VERSION.SDK_INT < 31 || am.canScheduleExactAlarms();
        try {
            if (exact) am.setExactAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, at, pi);
            else am.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, at, pi);
        } catch (SecurityException e) {
            am.setAndAllowWhileIdle(AlarmManager.RTC_WAKEUP, at, pi);
        }
    }

    static void cancel(Context c) {
        AlarmManager am = (AlarmManager) c.getSystemService(Context.ALARM_SERVICE);
        if (am != null) am.cancel(pending(c));
    }

    private static PendingIntent pending(Context c) {
        Intent i = new Intent(c, Watch.class).setAction("store.ffteditt.pahara.TICK");
        return PendingIntent.getBroadcast(c, 1, i, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    @Override
    public void onReceive(Context context, Intent intent) {
        final Context c = context.getApplicationContext();
        if (!Store.connected(c)) return;
        schedule(c, EVERY);                     // the next one first, so one failed check never stops the watch
        final PendingResult done = goAsync();
        new Thread(new Runnable() {
            @Override public void run() {
                try { check(c); } catch (Throwable ignored) { } finally { done.finish(); }
            }
        }).start();
    }

    /** One check. Also called when the app opens. */
    static void check(Context c) {
        if (!Store.connected(c)) return;
        SharedPreferences p = Store.p(c);
        long last = p.getLong("last", 0);
        String url = Store.site(c) + "/api/pahara.php?do=ev&since=" + last + "&k=" + Store.key(c);
        try {
            JSONObject j = new JSONObject(Net.get(url, 7000));
            if (!j.optBoolean("ok")) throw new java.io.IOException("bad answer");
            SharedPreferences.Editor e = p.edit();
            if (p.getBoolean("down", false)) {
                show(c, 900001, "ok", "🟢 সাইট আবার চালু", "ওয়েবসাইটে আবার পৌঁছানো যাচ্ছে।");
            }
            e.putInt("fails", 0).putBoolean("down", false).putBoolean("badkey", false);
            long now = j.optLong("last", 0);
            if (last > 0) {
                JSONArray ev = j.optJSONArray("events");
                for (int i = 0; ev != null && i < ev.length(); i++) {
                    JSONObject x = ev.getJSONObject(i);
                    show(c, (int) (x.optLong("id") % 900000), x.optString("lvl"), x.optString("title"), x.optString("body"));
                }
            }
            e.putLong("last", now).putLong("seen", System.currentTimeMillis()).apply();
        } catch (Net.KeyError ke) {
            if (!p.getBoolean("badkey", false)) {
                show(c, 900003, "bad", "🔑 সংযোগ বাতিল", "অ্যাডমিন প্যানেলে নতুন অ্যাপ key বানানো হয়েছে — অ্যাপ খুলে আবার কানেক্ট করো।");
                p.edit().putBoolean("badkey", true).apply();
            }
        } catch (Exception ex) {
            int fails = p.getInt("fails", 0) + 1;
            p.edit().putInt("fails", fails).apply();
            if (fails >= 5 && !p.getBoolean("down", false) && Net.online()) {
                show(c, 900002, "down", "🔴 ওয়েবসাইটে পৌঁছানো যাচ্ছে না!", Store.site(c) + " — ৫ মিনিট ধরে কোনো উত্তর নেই। ফোনের ইন্টারনেট ঠিক আছে।");
                p.edit().putBoolean("down", true).apply();
            }
        }
    }

    static void channels(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        if (nm == null) return;
        NotificationChannel a = new NotificationChannel(CH_ALERT, c.getString(R.string.ch_alert), NotificationManager.IMPORTANCE_HIGH);
        a.enableVibration(true);
        nm.createNotificationChannel(a);
        nm.createNotificationChannel(new NotificationChannel(CH_INFO, c.getString(R.string.ch_info), NotificationManager.IMPORTANCE_DEFAULT));
    }

    static void show(Context c, int id, String lvl, String title, String body) {
        channels(c);
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        if (nm == null) return;
        boolean urgent = "bad".equals(lvl) || "down".equals(lvl);
        Intent open = new Intent(c, MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP);
        PendingIntent pi = PendingIntent.getActivity(c, 2, open, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
        Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(c, urgent ? CH_ALERT : CH_INFO)
                : new Notification.Builder(c);
        b.setSmallIcon(R.drawable.ic_stat)
                .setContentTitle(title)
                .setContentText(body)
                .setStyle(new Notification.BigTextStyle().bigText(body))
                .setContentIntent(pi)
                .setAutoCancel(true)
                .setColor(urgent ? 0xFFFF5A5A : 0xFF3DDC97)
                .setWhen(System.currentTimeMillis())
                .setShowWhen(true);
        if (Build.VERSION.SDK_INT < 26) b.setPriority(urgent ? Notification.PRIORITY_HIGH : Notification.PRIORITY_DEFAULT);
        try { nm.notify(id, b.build()); } catch (SecurityException ignored) { /* notifications not allowed */ }
    }
}
