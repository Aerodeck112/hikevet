package ro.hikevet.flux

import android.content.Context
import android.os.Bundle
import android.os.PersistableBundle

/** Setarile telefonului: adresa serverului, tokenul primit la activare si configurarea Firebase de la server. */
class Prefs(context: Context) {
    private val p = context.applicationContext.getSharedPreferences("flux", Context.MODE_PRIVATE)

    var server: String
        get() = p.getString("server", null) ?: BuildConfig.DEFAULT_SERVER
        set(v) = p.edit().putString("server", v.trimEnd('/')).apply()
    var token: String?
        get() = p.getString("token", null)
        set(v) = p.edit().putString("token", v).apply()
    var pairingCode: String?
        get() = p.getString("pairing_code", null)
        set(v) = p.edit().putString("pairing_code", v).apply()
    var deviceName: String?
        get() = p.getString("device_name", null)
        set(v) = p.edit().putString("device_name", v).apply()
    var firebase: String?
        get() = p.getString("firebase", null)
        set(v) = p.edit().putString("firebase", v).apply()
    var pushToken: String?
        get() = p.getString("push_token", null)
        set(v) = p.edit().putString("push_token", v).apply()
    var pushSent: Boolean
        get() = p.getBoolean("push_sent", false)
        set(v) = p.edit().putBoolean("push_sent", v).apply()
    var maintenanceUntil: Long
        get() = p.getLong("maintenance_until", 0)
        set(v) = p.edit().putLong("maintenance_until", v).apply()

    val inMaintenance: Boolean get() = System.currentTimeMillis() < maintenanceUntil

    /** Datele puse in codul QR de admin (serverul, codul de activare, numele telefonului). */
    fun saveExtras(extras: PersistableBundle?) {
        if (extras == null) return
        extras.getString("server")?.takeIf { it.startsWith("https://") }?.let { server = it }
        extras.getString("pairing_code")?.takeIf { it.isNotBlank() }?.let { pairingCode = it }
        extras.getString("device_name")?.takeIf { it.isNotBlank() }?.let { deviceName = it }
    }

    fun saveExtras(extras: Bundle?) {
        if (extras == null) return
        val pb = PersistableBundle()
        for (k in listOf("server", "pairing_code", "device_name")) extras.getString(k)?.let { pb.putString(k, it) }
        saveExtras(pb)
    }
}
