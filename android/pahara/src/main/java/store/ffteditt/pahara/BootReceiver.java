package store.ffteditt.pahara;

import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;

/** 🔁 Starts the watch again after the phone restarts or the app is updated. */
public class BootReceiver extends BroadcastReceiver {
    @Override
    public void onReceive(Context c, Intent i) {
        if (Store.connected(c)) Watch.schedule(c, 30_000L);
    }
}
