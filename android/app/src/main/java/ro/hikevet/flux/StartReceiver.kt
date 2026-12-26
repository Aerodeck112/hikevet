package ro.hikevet.flux

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent

/** Dupa repornire sau dupa o actualizare a aplicatiei, ecranul echipei se deschide singur. */
class StartReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        Kiosk.applyPolicies(context)
        context.startActivity(Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    }
}
