package ro.hikevet.flux

import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/**
 * Actualizarea aplicatiei: serverul spune ce versiune are (vine cu pachetul de actualizare al platformei);
 * daca e mai noua, telefonul o descarca, verifica amprenta SHA-256 si, fiind administratorul telefonului,
 * o instaleaza fara intrebari. Android verifica in plus ca APK-ul e semnat cu aceeasi cheie.
 */
object Updater {
    @Volatile private var running = false

    fun maybeUpdate(context: Context, prefs: Prefs, versionCode: Int, url: String, sha256: String?) {
        if (running || versionCode <= BuildConfig.VERSION_CODE || !Kiosk.isOwner(context) || sha256.isNullOrBlank()) return
        if (!url.startsWith(prefs.server)) return
        running = true
        try {
            val file = File(context.cacheDir, "update.apk")
            val conn = URL(url).openConnection() as HttpURLConnection
            conn.setRequestProperty("User-Agent", Api.userAgent())
            conn.inputStream.use { input -> file.outputStream().use { input.copyTo(it) } }
            val digest = MessageDigest.getInstance("SHA-256").digest(file.readBytes()).joinToString("") { "%02x".format(it) }
            if (!digest.equals(sha256, ignoreCase = true)) {
                file.delete()
                return
            }
            val installer = context.packageManager.packageInstaller
            val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL).apply { setAppPackageName(context.packageName) }
            val id = installer.createSession(params)
            installer.openSession(id).use { session ->
                session.openWrite("hikevet-flux.apk", 0, file.length()).use { out -> file.inputStream().use { it.copyTo(out) }; session.fsync(out) }
                val pi = PendingIntent.getBroadcast(context, id, Intent(context, InstallResult::class.java), PendingIntent.FLAG_MUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
                session.commit(pi.intentSender)
            }
            file.delete()
        } catch (e: Exception) {
            // Se reincearca la urmatoarea pornire.
        } finally {
            running = false
        }
    }

    class InstallResult : BroadcastReceiver() {
        override fun onReceive(context: Context, intent: Intent) {
            // Dupa instalare, StartReceiver (MY_PACKAGE_REPLACED) redeschide aplicatia.
        }
    }
}
