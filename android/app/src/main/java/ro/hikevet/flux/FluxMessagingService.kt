package ro.hikevet.flux

import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Intent
import android.os.PowerManager
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import org.json.JSONObject
import kotlin.concurrent.thread

/**
 * Notificarile push de la server. Mesajul are doar tipul alertei si numele sarcinii (fara date despre pacient);
 * telefonul se aprinde, aduce ecranul echipei in fata si suna. Urgentele suna pana le preia cineva.
 */
class FluxMessagingService : FirebaseMessagingService() {
    override fun onNewToken(token: String) {
        val prefs = Prefs(this)
        prefs.pushToken = token
        prefs.pushSent = false
        sendToken(prefs)
    }

    override fun onMessageReceived(message: RemoteMessage) {
        val data = message.data
        val urgent = data["priority"] == "urgenta"
        wake()
        if (urgent) Alarm.ring(this, 30_000) else Alarm.beep(this, false)
        notify(data["title"] ?: "HiKeVet", data["body"] ?: "", urgent)
        // Administratorul telefonului poate deschide ecranul din fundal; pagina reia apoi alerta si sunetul.
        runCatching { startActivity(Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_SINGLE_TOP)) }
    }

    private fun wake() {
        val pm = getSystemService(PowerManager::class.java)
        @Suppress("DEPRECATION")
        val lock = pm.newWakeLock(PowerManager.SCREEN_BRIGHT_WAKE_LOCK or PowerManager.ACQUIRE_CAUSES_WAKEUP, "hikevet:alert")
        lock.acquire(10_000)
    }

    private fun notify(title: String, body: String, urgent: Boolean) {
        val open = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val n = android.app.Notification.Builder(this, if (urgent) FluxApplication.CHANNEL_URGENT else FluxApplication.CHANNEL_TASKS)
            .setSmallIcon(R.drawable.ic_notify)
            .setContentTitle(title)
            .setContentText(body)
            .setCategory(if (urgent) android.app.Notification.CATEGORY_ALARM else android.app.Notification.CATEGORY_MESSAGE)
            .setContentIntent(open)
            .setAutoCancel(true)
            .apply { if (urgent) setFullScreenIntent(open, true) }
            .setTimeoutAfter(if (urgent) 120_000 else 600_000)
            .build()
        runCatching { getSystemService(NotificationManager::class.java).notify(if (urgent) 1 else 2, n) }
    }

    companion object {
        fun sendToken(prefs: Prefs) {
            val token = prefs.pushToken ?: return
            if (prefs.token == null || prefs.pushSent) return
            thread {
                runCatching {
                    Api.request(prefs, "POST", "/flux/aplicatie/push", JSONObject().put("token", token).put("app_version", BuildConfig.VERSION_NAME))
                    prefs.pushSent = true
                }
            }
        }
    }
}
