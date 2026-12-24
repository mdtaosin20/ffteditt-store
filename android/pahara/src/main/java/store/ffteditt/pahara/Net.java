package store.ffteditt.pahara;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;

/** 🌐 Small web helper (no libraries). */
final class Net {
    private Net() {}

    /** The website said the key is wrong (a new app key was made on the admin page). */
    static final class KeyError extends IOException {
        KeyError() { super("key"); }
    }

    static String get(String url, int timeoutMs) throws IOException {
        HttpURLConnection h = (HttpURLConnection) new URL(url).openConnection();
        try {
            h.setConnectTimeout(timeoutMs);
            h.setReadTimeout(timeoutMs);
            h.setUseCaches(false);
            h.setRequestProperty("User-Agent", "FFT-Pahara-Android/1.0");
            int code = h.getResponseCode();
            if (code == 403) throw new KeyError();
            if (code >= 400) throw new IOException("HTTP " + code);
            return read(h.getInputStream());
        } finally {
            h.disconnect();
        }
    }

    /** Is the phone's own internet working? (so a dead phone network is not reported as “site down”) */
    static boolean online() {
        try {
            HttpURLConnection h = (HttpURLConnection) new URL("https://connectivitycheck.gstatic.com/generate_204").openConnection();
            h.setConnectTimeout(3000);
            h.setReadTimeout(3000);
            int code = h.getResponseCode();
            h.disconnect();
            return code == 204;
        } catch (IOException e) {
            return false;
        }
    }

    private static String read(InputStream in) throws IOException {
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        byte[] buf = new byte[8192];
        int n;
        while ((n = in.read(buf)) > 0) {
            b.write(buf, 0, n);
            if (b.size() > 2_000_000) throw new IOException("too big");
        }
        in.close();
        return new String(b.toByteArray(), StandardCharsets.UTF_8);
    }
}
