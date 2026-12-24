package store.ffteditt.pahara;

import android.content.Context;
import android.content.SharedPreferences;
import android.net.Uri;

import java.util.regex.Matcher;
import java.util.regex.Pattern;

/** 💾 The saved connection (website + app key) and the watch state. */
final class Store {
    private Store() {}

    static SharedPreferences p(Context c) { return c.getSharedPreferences("pahara", Context.MODE_PRIVATE); }
    static String site(Context c) { return p(c).getString("site", ""); }
    static String key(Context c) { return p(c).getString("key", ""); }
    static boolean connected(Context c) { return !site(c).isEmpty() && !key(c).isEmpty(); }

    static void save(Context c, String site, String key) {
        p(c).edit().clear().putString("site", site).putString("key", key).apply();
    }

    static void clear(Context c) { p(c).edit().clear().apply(); }

    /** "ffteditt.store", "https://ffteditt.store/pahara/#t=…" → "https://ffteditt.store" (no path, no slash at the end). */
    static String cleanSite(String s) {
        s = s == null ? "" : s.trim();
        if (s.isEmpty()) return "";
        if (!s.matches("(?i)^https?://.*")) s = "https://" + s;
        Uri u = Uri.parse(s);
        if (u.getHost() == null || u.getHost().isEmpty()) return "";
        String scheme = u.getScheme() == null ? "https" : u.getScheme().toLowerCase();
        return scheme + "://" + u.getHost().toLowerCase() + (u.getPort() > 0 ? ":" + u.getPort() : "");
    }

    private static final Pattern KEY = Pattern.compile("([a-fA-F0-9]{32,})");

    /** The key inside a pasted link ("…#t=KEY") or the key itself. */
    static String findKey(String s) {
        if (s == null) return "";
        Matcher m = Pattern.compile("[#?&]t=([a-fA-F0-9]{32,})").matcher(s);
        if (m.find()) return m.group(1).toLowerCase();
        m = KEY.matcher(s.trim());
        return m.find() ? m.group(1).toLowerCase() : "";
    }

    /** The website inside a pasted link, or "" when only a key was pasted. */
    static String findSite(String s) {
        if (s == null) return "";
        Matcher m = Pattern.compile("(?i)https?://[^\\s/#?]+").matcher(s);
        return m.find() ? cleanSite(m.group()) : "";
    }
}
