package ro.hikevet.flux

import android.app.Activity
import android.app.admin.DevicePolicyManager
import android.app.admin.SystemUpdatePolicy
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.os.BatteryManager
import android.os.UserManager
import android.provider.Settings

/**
 * Modul kiosk: cand aplicatia e administratorul telefonului (configurat prin codul QR), telefonul ruleaza doar
 * HiKeVet Flux. Butonul de pornire si meniul de oprire raman; bara de notificari, aplicatiile si setarile nu.
 */
object Kiosk {
    fun admin(context: Context) = ComponentName(context, AdminReceiver::class.java)

    fun dpm(context: Context): DevicePolicyManager = context.getSystemService(DevicePolicyManager::class.java)

    fun isOwner(context: Context) = dpm(context).isDeviceOwnerApp(context.packageName)

    fun applyPolicies(context: Context) {
        if (!isOwner(context)) return
        val dpm = dpm(context)
        val admin = admin(context)
        runCatching { dpm.setLockTaskPackages(admin, arrayOf(context.packageName)) }
        runCatching { dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_GLOBAL_ACTIONS) }
        runCatching {
            val home = IntentFilter(Intent.ACTION_MAIN).apply {
                addCategory(Intent.CATEGORY_HOME)
                addCategory(Intent.CATEGORY_DEFAULT)
            }
            dpm.addPersistentPreferredActivity(admin, home, ComponentName(context, MainActivity::class.java))
        }
        runCatching { dpm.setKeyguardDisabled(admin, true) }
        runCatching { dpm.setStatusBarDisabled(admin, true) }
        runCatching {
            val plugged = BatteryManager.BATTERY_PLUGGED_AC or BatteryManager.BATTERY_PLUGGED_USB or BatteryManager.BATTERY_PLUGGED_WIRELESS
            dpm.setGlobalSetting(admin, Settings.Global.STAY_ON_WHILE_PLUGGED_IN, plugged.toString())
        }
        runCatching {
            dpm.setPermissionGrantState(admin, context.packageName, android.Manifest.permission.POST_NOTIFICATIONS,
                DevicePolicyManager.PERMISSION_GRANT_STATE_GRANTED)
        }
        // Actualizarile de sistem se instaleaza noaptea, intre 02:00 si 04:00.
        runCatching { dpm.setSystemUpdatePolicy(admin, SystemUpdatePolicy.createWindowedInstallPolicy(120, 240)) }
        for (r in listOf(UserManager.DISALLOW_ADD_USER, UserManager.DISALLOW_SAFE_BOOT)) {
            runCatching { dpm.addUserRestriction(admin, r) }
        }
    }

    /** Intra in kiosk (doar daca telefonul e administrat si nu e in mentenanta). */
    fun enter(activity: Activity) {
        if (!isOwner(activity) || Prefs(activity).inMaintenance) return
        runCatching { dpm(activity).setStatusBarDisabled(admin(activity), true) }
        runCatching { activity.startLockTask() }
    }

    /** Mentenanta: 30 de minute fara kiosk, pentru Wi-Fi si setari. Revine singur la repornirea aplicatiei dupa termen. */
    fun leave(activity: Activity) {
        Prefs(activity).maintenanceUntil = System.currentTimeMillis() + 30 * 60 * 1000
        runCatching { activity.stopLockTask() }
        if (isOwner(activity)) runCatching { dpm(activity).setStatusBarDisabled(admin(activity), false) }
    }

    fun endMaintenance(activity: Activity) {
        Prefs(activity).maintenanceUntil = 0
        enter(activity)
    }
}
