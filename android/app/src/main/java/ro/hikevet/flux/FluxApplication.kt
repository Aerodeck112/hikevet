package ro.hikevet.flux

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.media.AudioAttributes
import android.media.RingtoneManager
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import org.json.JSONObject

class FluxApplication : Application() {
    override fun onCreate() {
        super.onCreate()
        createChannels()
        initFirebase(Prefs(this).firebase)
    }

    private fun createChannels() {
        val nm = getSystemService(NotificationManager::class.java)
        val alarm = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_ALARM).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
        nm.createNotificationChannel(NotificationChannel(CHANNEL_URGENT, "Urgențe", NotificationManager.IMPORTANCE_HIGH).apply {
            setSound(RingtoneManager.getDefaultUri(RingtoneManager.TYPE_ALARM), alarm)
            enableVibration(true)
            setBypassDnd(true)
            lockscreenVisibility = android.app.Notification.VISIBILITY_PUBLIC
        })
        nm.createNotificationChannel(NotificationChannel(CHANNEL_TASKS, "Sarcini", NotificationManager.IMPORTANCE_HIGH).apply {
            enableVibration(true)
            lockscreenVisibility = android.app.Notification.VISIBILITY_PUBLIC
        })
    }

    /**
     * Firebase se porneste cu datele primite de la server (nu sunt incluse in aplicatie), ca acelasi APK sa
     * mearga cu proiectul Firebase al clinicii.
     */
    fun initFirebase(config: String?): Boolean {
        if (config.isNullOrBlank()) return false
        if (FirebaseApp.getApps(this).isNotEmpty()) return true
        return try {
            val c = JSONObject(config)
            val options = FirebaseOptions.Builder()
                .setProjectId(c.getString("project_id"))
                .setApplicationId(c.getString("app_id"))
                .setApiKey(c.getString("api_key"))
                .setGcmSenderId(c.optString("sender_id"))
                .build()
            FirebaseApp.initializeApp(this, options)
            FirebaseMessaging.getInstance().isAutoInitEnabled = true
            true
        } catch (e: Exception) {
            false
        }
    }

    companion object {
        const val CHANNEL_URGENT = "urgent"
        const val CHANNEL_TASKS = "tasks"
    }
}
